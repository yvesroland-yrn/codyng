<?php

namespace App\Models;

use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProspectReminder extends Model
{
    use HasFactory, OwnedByUser;

    protected $fillable = [
        'prospect_id', 'user_id', 'due_at', 'type', 'note', 'status', 'origin',
        'completed_at', 'notified_at',
    ];

    protected $attributes = ['status' => 'pending', 'type' => 'follow_up', 'origin' => 'manual'];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'completed_at' => 'datetime',
            'notified_at' => 'datetime',
            'status' => ReminderStatus::class,
            'type' => ReminderType::class,
        ];
    }

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', ReminderStatus::Pending->value);
    }
}
