<?php

namespace App\Models;

use App\Enums\CampaignStatus;
use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Campaign extends Model
{
    use HasFactory, OwnedByUser, SoftDeletes;

    protected $fillable = [
        'user_id', 'name', 'objective', 'target_audience', 'starts_on', 'ends_on',
        'status', 'target_conversions',
    ];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'status' => CampaignStatus::class,
        ];
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class);
    }

    public function prospects(): BelongsToMany
    {
        return $this->belongsToMany(Prospect::class, 'campaign_prospects')
            ->withPivot(['status', 'contacted_at', 'converted_at'])->withTimestamps();
    }

    public function campaignProspects(): HasMany
    {
        return $this->hasMany(CampaignProspect::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }
}
