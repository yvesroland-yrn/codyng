<?php

namespace App\Models;

use App\Enums\InboxChannelType;
use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Canal client connecté (robot Telegram, numéro WhatsApp, boîte e-mail).
 * Les identifiants sont chiffrés en base et masqués de toute sérialisation.
 */
class InboxChannel extends Model
{
    use OwnedByUser;

    protected $fillable = [
        'user_id', 'type', 'name', 'credentials', 'address', 'is_active', 'auto_reply',
        'connected_at', 'last_synced_at', 'sync_state', 'last_error',
    ];

    protected $hidden = ['credentials'];

    protected $attributes = ['is_active' => true, 'auto_reply' => false];

    protected function casts(): array
    {
        return [
            'type' => InboxChannelType::class,
            'credentials' => 'encrypted:array',
            'is_active' => 'boolean',
            'auto_reply' => 'boolean',
            'connected_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'sync_state' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (InboxChannel $channel) {
            $channel->uuid ??= (string) Str::uuid();
            // Secret propre au canal : il authentifie les webhooks entrants.
            $channel->credentials = ($channel->credentials ?? []) + ['webhook_secret' => Str::random(48)];
        });
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(InboxConversation::class);
    }

    public function credential(string $key, mixed $default = null): mixed
    {
        return ($this->credentials ?? [])[$key] ?? $default;
    }

    public function webhookUrl(): ?string
    {
        return $this->type === InboxChannelType::Email
            ? null
            : route("webhooks.{$this->type->value}", ['channel' => $this->uuid]);
    }

    /** Lien public à partager aux clients. */
    public function publicLink(): ?string
    {
        if (! $this->address) {
            return null;
        }

        return match ($this->type) {
            InboxChannelType::Telegram => 'https://t.me/'.ltrim($this->address, '@'),
            InboxChannelType::Whatsapp => 'https://wa.me/'.preg_replace('/\D+/', '', $this->address),
            InboxChannelType::Email => null,
        };
    }
}
