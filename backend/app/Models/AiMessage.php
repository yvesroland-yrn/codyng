<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiMessage extends Model
{
    protected $fillable = [
        'ai_conversation_id', 'role', 'content', 'tool_calls', 'pending_action',
        'action_status', 'input_tokens', 'output_tokens',
    ];

    protected function casts(): array
    {
        return ['tool_calls' => 'array', 'pending_action' => 'array'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }
}
