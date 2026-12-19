<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\MessageStatus;
use App\Enums\MessageTone;
use App\Enums\MessageType;
use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Message commercial préparé. CODYNG ne l'envoie jamais lui-même :
 * l'utilisateur le copie, le partage ou l'ouvre dans WhatsApp.
 */
class Message extends Model
{
    use OwnedByUser;

    protected $fillable = [
        'user_id', 'prospect_id', 'campaign_id', 'product_id', 'type', 'tone', 'channel',
        'body', 'generated_by_ai', 'status', 'sent_at',
    ];

    protected $attributes = ['status' => 'draft', 'channel' => 'whatsapp', 'generated_by_ai' => false];

    protected function casts(): array
    {
        return [
            'type' => MessageType::class,
            'tone' => MessageTone::class,
            'channel' => Channel::class,
            'status' => MessageStatus::class,
            'generated_by_ai' => 'boolean',
            'sent_at' => 'datetime',
        ];
    }

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
