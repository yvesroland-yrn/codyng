<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignProspect extends Model
{
    protected $fillable = ['campaign_id', 'prospect_id', 'status', 'contacted_at', 'converted_at'];

    protected function casts(): array
    {
        return ['contacted_at' => 'datetime', 'converted_at' => 'datetime'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }
}
