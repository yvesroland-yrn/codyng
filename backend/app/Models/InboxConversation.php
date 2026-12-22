<?php

namespace App\Models;

use App\Enums\InboxChannelType;
use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Échange avec un client sur un canal. */
class InboxConversation extends Model
{
    use OwnedByUser;

    protected $fillable = [
        'inbox_channel_id', 'user_id', 'prospect_id', 'external_id', 'alt_external_id', 'contact_name',
        'contact_phone', 'contact_handle', 'subject', 'agent_enabled', 'needs_human', 'needs_human_reason',
        'unread_count', 'last_message_preview', 'last_message_at', 'last_inbound_at',
    ];

    protected $attributes = ['agent_enabled' => true, 'needs_human' => false, 'unread_count' => 0];

    protected function casts(): array
    {
        return [
            'agent_enabled' => 'boolean',
            'needs_human' => 'boolean',
            'last_message_at' => 'datetime',
            'last_inbound_at' => 'datetime',
        ];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(InboxChannel::class, 'inbox_channel_id');
    }

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(InboxMessage::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(CustomerOrder::class);
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->contact_name ?: ($this->contact_phone ?: ($this->contact_handle ?: 'Client'));
    }

    /** L'agent répond-il seul dans cette conversation ? */
    public function agentAnswers(): bool
    {
        $channel = $this->channel;

        return $this->agent_enabled && $channel->is_active && $channel->auto_reply && $channel->type->supportsAutoReply();
    }

    /**
     * WhatsApp n'accepte un message libre que dans les 24 heures qui suivent
     * le dernier message du client.
     */
    public function replyWindowClosed(): bool
    {
        return $this->channel->type === InboxChannelType::Whatsapp
            && ($this->last_inbound_at === null || $this->last_inbound_at->lt(now()->subDay()));
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(fn (Builder $q) => $q
            ->whereLike('contact_name', $like)
            ->orWhereLike('contact_phone', $like)
            ->orWhereLike('contact_handle', $like)
            ->orWhereLike('last_message_preview', $like));
    }
}
