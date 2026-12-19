<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\MessageTone;
use App\Enums\MessageType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessageTemplate extends Model
{
    protected $fillable = ['user_id', 'name', 'type', 'tone', 'channel', 'body'];

    protected function casts(): array
    {
        return [
            'type' => MessageType::class,
            'tone' => MessageTone::class,
            'channel' => Channel::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
