<?php

namespace App\Models;

use App\Enums\InteractionType;
use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProspectInteraction extends Model
{
    use OwnedByUser;

    protected $fillable = ['prospect_id', 'user_id', 'type', 'summary', 'outcome', 'occurred_at', 'meta'];

    protected function casts(): array
    {
        return [
            'type' => InteractionType::class,
            'occurred_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }
}
