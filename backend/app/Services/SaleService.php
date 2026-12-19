<?php

namespace App\Services;

use App\Enums\InteractionType;
use App\Enums\ProspectStage;
use App\Models\CampaignProspect;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Prospect;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enregistrement des ventes. Une vente à un prospect le convertit en
 * client et le fait passer à l'étape « Vente réalisée ».
 */
class SaleService
{
    public function __construct(
        private readonly ProspectService $prospects,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array{customer_id?: int, prospect_id?: int, campaign_id?: int, sold_at?: string, notes?: string,
     *               items: list<array{product_id: int, quantity: int, unit_price?: float}>}  $data
     */
    public function record(User $seller, array $data): Sale
    {
        return DB::transaction(function () use ($seller, $data) {
            $prospect = isset($data['prospect_id']) ? Prospect::findOrFail($data['prospect_id']) : null;
            $customer = isset($data['customer_id'])
                ? Customer::findOrFail($data['customer_id'])
                : ($prospect ? $this->convert($prospect, $seller) : null);

            if (! $customer) {
                throw ValidationException::withMessages(['customer_id' => 'Indiquez un client ou un prospect.']);
            }

            $sale = Sale::create([
                'user_id' => $seller->id,
                'customer_id' => $customer->id,
                'prospect_id' => $prospect?->id,
                'campaign_id' => $data['campaign_id'] ?? null,
                'sold_at' => $data['sold_at'] ?? now(),
                'notes' => $data['notes'] ?? null,
                'currency' => 'XOF',
            ]);

            $products = Product::whereIn('id', collect($data['items'])->pluck('product_id'))->get()->keyBy('id');
            $total = 0;
            foreach ($data['items'] as $i => $item) {
                $product = $products[$item['product_id']];
                // Le prix vient de la saisie, sinon du catalogue ; jamais inventé.
                $unit = $item['unit_price'] ?? $product->price;
                if ($unit === null) {
                    throw ValidationException::withMessages([
                        "items.$i.unit_price" => "Le produit « {$product->name} » n'a pas de prix au catalogue : saisissez le prix de vente.",
                    ]);
                }
                $line = round((float) $unit * (int) $item['quantity'], 2);
                $sale->items()->create([
                    'product_id' => $product->id,
                    'quantity' => $item['quantity'],
                    'unit_price' => $unit,
                    'line_total' => $line,
                ]);
                $total += $line;
            }
            $sale->update(['total_amount' => $total]);

            $customer->first_purchase_at ??= $sale->sold_at;
            $customer->save();

            if ($prospect) {
                $prospect->interactions()->create([
                    'user_id' => $seller->id,
                    'type' => InteractionType::Other,
                    'summary' => 'Vente enregistrée : '.number_format($total, 0, ',', ' ').' FCFA',
                    'occurred_at' => $sale->sold_at,
                    'meta' => ['sale_id' => $sale->id],
                ]);
                if ($sale->campaign_id) {
                    CampaignProspect::where('campaign_id', $sale->campaign_id)->where('prospect_id', $prospect->id)
                        ->update(['status' => 'converted', 'converted_at' => $sale->sold_at]);
                }
            }

            $this->logger->log('sale.recorded', $sale, ['total' => $total], $seller);

            return $sale->load(['items.product', 'customer']);
        });
    }

    public function cancel(Sale $sale, User $actor): Sale
    {
        $sale->update(['status' => 'cancelled']);
        $this->logger->log('sale.cancelled', $sale, [], $actor);

        return $sale;
    }

    /** Crée (ou retrouve) la fiche client d'un prospect et l'avance dans le pipeline. */
    public function convert(Prospect $prospect, User $actor): Customer
    {
        $customer = $prospect->customer_id ? Customer::find($prospect->customer_id) : null;
        if (! $customer) {
            $customer = Customer::create([
                'user_id' => $prospect->user_id,
                'name' => $prospect->full_name,
                'phone' => $prospect->phone,
                'email' => $prospect->email,
                'city' => $prospect->city,
            ]);
            $prospect->forceFill(['customer_id' => $customer->id])->save();
        }

        if (! in_array($prospect->stage, [ProspectStage::Won, ProspectStage::Loyal], true)) {
            $this->prospects->moveToStage($prospect, ProspectStage::Won, $actor);
        }

        return $customer;
    }
}
