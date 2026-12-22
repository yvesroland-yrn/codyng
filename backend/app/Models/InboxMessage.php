<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Message reçu d'un client, ou envoyé par l'agent ou un conseiller. */
class InboxMessage extends Model
{
    public const CUSTOMER = 'customer';

    public const AGENT = 'agent';

    public const HUMAN = 'human';

    protected $fillable = [
        'inbox_conversation_id', 'author', 'sent_by_user_id', 'external_id', 'body', 'status', 'error', 'processed_at',
    ];

    protected function casts(): array
    {
        return ['processed_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(InboxConversation::class, 'inbox_conversation_id');
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_user_id');
    }

    /** Messages de clients encore sans traitement ; au-delà d'un jour, répondre n'a plus de sens. */
    public function scopeAwaitingAgent(Builder $query): Builder
    {
        return $query->where('author', self::CUSTOMER)
            ->whereNull('processed_at')
            ->where('created_at', '>=', now()->subDay());
    }
}
