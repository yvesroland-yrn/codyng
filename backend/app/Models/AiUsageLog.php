<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiUsageLog extends Model
{
    protected $fillable = [
        'user_id', 'ai_provider_id', 'feature', 'model', 'input_tokens', 'output_tokens',
        'cost_usd', 'latency_ms', 'status', 'error',
    ];

    protected function casts(): array
    {
        return ['cost_usd' => 'decimal:6'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'ai_provider_id');
    }
}
