<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\CustomerOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Suivi des commandes clients, jusqu'à leur enregistrement comme vente. */
class CustomerOrderService
{
    public function __construct(
        private readonly SaleService $sales,
        private readonly ActivityLogger $logger,
    ) {}

    public function accept(CustomerOrder $order, User $actor): CustomerOrder
    {
        return $this->transition($order, [OrderStatus::New], OrderStatus::Confirmed, $actor);
    }

    public function cancel(CustomerOrder $order, User $actor): CustomerOrder
    {
        return $this->transition($order, [OrderStatus::New, OrderStatus::Confirmed], OrderStatus::Cancelled, $actor);
    }

    /** Livrée et payée : la commande devient une vente du responsable (hors frais de livraison). */
    public function deliver(CustomerOrder $order, User $actor): CustomerOrder
    {
        return $this->transition($order, [OrderStatus::New, OrderStatus::Confirmed], OrderStatus::Delivered, $actor, function (CustomerOrder $order) {
            $sale = $this->sales->record($order->user, [
                'prospect_id' => $order->prospect_id,
                'notes' => "Commande {$order->number}",
                'items' => $order->items->map(fn ($item) => [
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                ])->all(),
            ]);
            $order->sale_id = $sale->id;
        });
    }

    private function transition(CustomerOrder $order, array $from, OrderStatus $to, User $actor, ?callable $before = null): CustomerOrder
    {
        return DB::transaction(function () use ($order, $from, $to, $actor, $before) {
            // Relue sous verrou : un double clic ne crée pas deux ventes.
            $order = CustomerOrder::with(['items', 'user'])->lockForUpdate()->findOrFail($order->id);
            if (! in_array($order->status, $from, true)) {
                throw ValidationException::withMessages(['status' => "Cette commande est déjà « {$order->status->label()} »."]);
            }
            if ($before) {
                $before($order);
            }
            $order->status = $to;
            $order->save();
            $this->logger->log("order.{$to->value}", $order, ['number' => $order->number], $actor);

            return $order;
        });
    }
}
