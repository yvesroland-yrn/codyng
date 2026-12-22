<?php

namespace App\Ai\Customer\Tools;

use App\Ai\Customer\CustomerPrompt;
use App\Enums\OrderStatus;
use App\Inbox\BusinessProfile;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class PrepareOrder extends CustomerTool
{
    use ValidatesContact;

    public function name(): string
    {
        return 'prepare_order';
    }

    public function description(): string
    {
        return 'Calcule le récapitulatif d\'une commande (prix du catalogue, livraison, total) sans l\'enregistrer. À envoyer au client pour confirmation. Remplace le récapitulatif précédent.';
    }

    public function properties(): array
    {
        return [
            'items' => ['type' => 'array', 'items' => [
                'type' => 'object',
                'properties' => [
                    'product_id' => ['type' => 'integer', 'description' => 'product_id donné par search_products'],
                    'quantity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                ],
                'required' => ['product_id', 'quantity'],
            ]],
            ...$this->contactProperties(),
            'fulfilment' => ['type' => 'string', 'enum' => ['delivery', 'pickup'], 'description' => 'Livraison ou retrait sur place'],
            'delivery_zone' => ['type' => 'string', 'description' => 'Zone de livraison, telle qu\'écrite dans la fiche de l\'entreprise'],
            'delivery_address' => ['type' => 'string', 'description' => 'Adresse ou repère précis'],
            'notes' => ['type' => 'string'],
        ];
    }

    public function required(): array
    {
        return ['items', 'customer_name', 'fulfilment'];
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
            ...$this->contactRules(),
            'fulfilment' => ['required', 'in:delivery,pickup'],
            'delivery_zone' => ['nullable', 'required_if:fulfilment,delivery', 'string', 'max:120'],
            'delivery_address' => ['nullable', 'required_if:fulfilment,delivery', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function writes(): bool
    {
        return true;
    }

    public function execute(InboxConversation $conversation, array $input): array
    {
        $phone = $this->phone($conversation, $input);
        $delivery = $input['fulfilment'] === 'delivery';
        [$zone, $fee] = $delivery ? $this->delivery($input['delivery_zone']) : [null, 0];

        $products = Product::available()->findMany(array_column($input['items'], 'product_id'))->keyBy('id');
        $lines = [];
        foreach ($input['items'] as $item) {
            $product = $products->get($item['product_id'])
                ?? $this->fail("Produit {$item['product_id']} introuvable ou en rupture : vérifie avec search_products.");
            if ($product->price === null) {
                $this->fail("« {$product->name} » n'a pas de prix au catalogue : passe la main à un conseiller.");
            }
            $lines[] = [
                'product_id' => $product->id,
                'quantity' => $item['quantity'],
                'unit_price' => $product->price,
                'line_total' => round((float) $product->price * $item['quantity'], 2),
            ];
        }

        $order = DB::transaction(function () use ($conversation, $input, $phone, $delivery, $zone, $fee, $lines) {
            $conversation->orders()->where('status', OrderStatus::Draft)->get()->each->delete();
            $order = $conversation->orders()->create([
                'user_id' => $conversation->user_id,
                'customer_name' => $input['customer_name'],
                'customer_phone' => $phone,
                'fulfilment' => $input['fulfilment'],
                'delivery_zone' => $zone,
                'delivery_address' => $delivery ? $input['delivery_address'] : null,
                'delivery_fee' => $fee,
                'subtotal' => array_sum(array_column($lines, 'line_total')),
                'notes' => $input['notes'] ?? null,
                'prepared_after_message_id' => $conversation->messages()->where('author', InboxMessage::CUSTOMER)->max('id'),
            ]);
            $order->items()->createMany($lines);

            return $order;
        });

        return [
            'statut' => 'NON enregistrée : le client doit d\'abord confirmer ce récapitulatif.',
            'articles' => array_map(fn ($l) => "{$l['quantity']} × {$products[$l['product_id']]->name} = ".CustomerPrompt::money($l['line_total']), $lines),
            'livraison' => match (true) {
                ! $delivery => 'Retrait sur place',
                $fee === null => "{$zone} : frais à confirmer par un conseiller, en plus du total",
                default => "{$zone} : ".CustomerPrompt::money($fee),
            },
            'adresse' => $order->delivery_address,
            'nom' => $order->customer_name,
            'telephone' => $phone,
            'total' => CustomerPrompt::money($order->total),
        ];
    }

    /** @return array{0: string, 1: int|float|null} zone et frais (null si aucun tarif n'est renseigné) */
    private function delivery(string $name): array
    {
        $profile = BusinessProfile::load();
        if (! $profile->get('delivery_zones')) {
            return [$name, null];
        }
        $zone = $profile->deliveryZone($name)
            ?? $this->fail('Zone de livraison inconnue. Zones possibles : '.implode(', ', array_column($profile->get('delivery_zones'), 'name')).'. Sinon, passe la main à un conseiller.');

        return [$zone['name'], $zone['fee']];
    }
}
