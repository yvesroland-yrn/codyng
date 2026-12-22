<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Commande passée par un client auprès de l'agent. Elle ne devient une
 * vente (chiffre d'affaires) qu'une fois livrée et payée.
 */
class CustomerOrder extends Model
{
    use OwnedByUser;

    protected $fillable = [
        'user_id', 'inbox_conversation_id', 'prospect_id', 'sale_id', 'status', 'customer_name', 'customer_phone',
        'fulfilment', 'delivery_zone', 'delivery_address', 'delivery_fee', 'subtotal', 'currency', 'notes',
        'prepared_after_message_id', 'customer_confirmed_at',
    ];

    protected $attributes = ['status' => 'draft', 'currency' => 'XOF', 'fulfilment' => 'delivery'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'delivery_fee' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'customer_confirmed_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(CustomerOrderItem::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(InboxConversation::class, 'inbox_conversation_id');
    }

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function getNumberAttribute(): string
    {
        return 'CMD-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** Total à payer, livraison comprise quand ses frais sont connus. */
    public function getTotalAttribute(): float
    {
        return (float) $this->subtotal + (float) $this->delivery_fee;
    }
}
