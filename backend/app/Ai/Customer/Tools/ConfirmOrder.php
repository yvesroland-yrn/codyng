<?php

namespace App\Ai\Customer\Tools;

use App\Ai\Customer\CustomerPrompt;
use App\Enums\InteractionType;
use App\Enums\OrderStatus;
use App\Inbox\InboxService;
use App\Inbox\ProspectLinker;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use Illuminate\Support\Facades\DB;

class ConfirmOrder extends CustomerTool
{
    public function __construct(private readonly ProspectLinker $linker) {}

    public function name(): string
    {
        return 'confirm_order';
    }

    public function description(): string
    {
        return 'Enregistre la commande préparée. À appeler seulement après que le client a dit oui au récapitulatif, dans un nouveau message.';
    }

    public function writes(): bool
    {
        return true;
    }

    public function execute(InboxConversation $conversation, array $input): array
    {
        $order = DB::transaction(function () use ($conversation) {
            $order = $conversation->orders()->where('status', OrderStatus::Draft)->lockForUpdate()->latest('id')->first();
            if (! $order) {
                $this->fail('Aucun récapitulatif en attente : appelle d\'abord prepare_order.');
            }
            // Garantie côté serveur : le modèle ne peut pas valider à la place du client.
            $answered = $conversation->messages()->where('author', InboxMessage::CUSTOMER)
                ->where('id', '>', (int) $order->prepared_after_message_id)->exists();
            if (! $answered) {
                $this->fail('Le client n\'a pas encore répondu au récapitulatif : envoie-le et attends sa réponse.');
            }

            $prospect = $this->linker->link($conversation, $order->customer_name, $order->customer_phone);
            $order->update([
                'status' => OrderStatus::New,
                'prospect_id' => $prospect->id,
                'customer_confirmed_at' => now(),
            ]);
            $prospect->interactions()->create([
                'user_id' => $conversation->user_id,
                'type' => InteractionType::Other,
                'summary' => "Commande {$order->number} : ".CustomerPrompt::money($order->total)." ({$conversation->channel->type->label()})",
                'occurred_at' => now(),
                'meta' => ['customer_order_id' => $order->id],
            ]);

            return $order;
        });

        app(InboxService::class)->notifyOwner($conversation, 'new_order', 'Nouvelle commande',
            "{$order->number} de {$order->customer_name} : ".CustomerPrompt::money($order->total));

        return [
            'statut' => 'Commande enregistrée.',
            'numero' => $order->number,
            'total' => CustomerPrompt::money($order->total),
            'suite' => 'Un conseiller contactera le client pour la livraison ou le retrait.',
        ];
    }
}
