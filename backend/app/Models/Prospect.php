<?php

namespace App\Models;

use App\Enums\ConsentStatus;
use App\Enums\InterestLevel;
use App\Enums\ProspectStage;
use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Prospect extends Model
{
    use HasFactory, OwnedByUser, SoftDeletes;

    protected $fillable = [
        'user_id', 'prospect_source_id', 'customer_id', 'referred_by_customer_id',
        'first_name', 'last_name', 'phone', 'phone_normalized', 'email', 'city', 'country',
        'profession', 'interests', 'needs', 'stage', 'interest_level', 'interest_reason',
        'interest_evaluated_at', 'consent_status', 'consent_at', 'do_not_contact',
        'opted_out_at', 'last_contacted_at', 'next_follow_up_at', 'lost_reason',
    ];

    protected $attributes = [
        'stage' => 'new',
        'consent_status' => 'unknown',
        'country' => 'CI',
        'do_not_contact' => false,
    ];

    protected function casts(): array
    {
        return [
            'interests' => 'array',
            'stage' => ProspectStage::class,
            'interest_level' => InterestLevel::class,
            'consent_status' => ConsentStatus::class,
            'do_not_contact' => 'boolean',
            'interest_evaluated_at' => 'datetime',
            'consent_at' => 'datetime',
            'opted_out_at' => 'datetime',
            'last_contacted_at' => 'datetime',
            'next_follow_up_at' => 'datetime',
        ];
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    // ---- Relations -------------------------------------------------------

    public function source(): BelongsTo
    {
        return $this->belongsTo(ProspectSource::class, 'prospect_source_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'referred_by_customer_id');
    }

    public function interactions(): HasMany
    {
        return $this->hasMany(ProspectInteraction::class)->latest('occurred_at');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ProspectNote::class)->latest();
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(ProspectReminder::class)->orderBy('due_at');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->latest();
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function campaigns(): BelongsToMany
    {
        return $this->belongsToMany(Campaign::class, 'campaign_prospects')
            ->withPivot(['status', 'contacted_at', 'converted_at'])->withTimestamps();
    }

    // ---- Règles métier ---------------------------------------------------

    /** Un prospect peut-il recevoir un message ou une relance ? */
    public function isContactable(): bool
    {
        return ! $this->do_not_contact
            && $this->consent_status !== ConsentStatus::Refused
            && $this->stage !== ProspectStage::Lost;
    }

    public function scopeContactable(Builder $query): Builder
    {
        return $query->where('do_not_contact', false)
            ->where('consent_status', '!=', ConsentStatus::Refused->value)
            ->where('stage', '!=', ProspectStage::Lost->value);
    }

    public function scopeFollowUpDue(Builder $query, ?\DateTimeInterface $until = null): Builder
    {
        return $query->contactable()
            ->whereNotNull('next_follow_up_at')
            ->where('next_follow_up_at', '<=', $until ?? now()->endOfDay());
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(fn (Builder $q) => $q
            ->where('first_name', 'like', $like)
            ->orWhere('last_name', 'like', $like)
            ->orWhere('phone', 'like', $like)
            ->orWhere('email', 'like', $like)
            ->orWhere('city', 'like', $like)
            ->orWhere('profession', 'like', $like));
    }
}
