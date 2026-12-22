<?php

namespace App\Ai\Customer\Tools;

use App\Ai\Customer\CustomerPrompt;
use App\Enums\OrderStatus;
use App\Models\CustomerOrder;
use App\Models\InboxConversation;

class ListMyOrders extends CustomerTool
{
    public function name(): string
    {
        return 'list_my_orders';
    }

    public function description(): string
    {
        return 'Commandes déjà enregistrées par ce client dans cette conversation, avec leur état.';
    }

    public function execute(InboxConversation $conversation, array $input): array
    {
        $orders = $conversation->orders()->with('items.product')->where('status', '!=', OrderStatus::Draft)
            ->latest('id')->limit(5)->get();

        return ['commandes' => $orders->map(fn (CustomerOrder $o) => [
            'numero' => $o->number,
            'date' => $o->customer_confirmed_at?->format('d/m/Y'),
            'etat' => $o->status->label(),
            'articles' => $o->items->map(fn ($i) => "{$i->quantity} × {$i->product->name}")->all(),
            'total' => CustomerPrompt::money($o->total),
        ])->all()];
    }
}
