<?php

namespace App\Models;

use App\Enums\SourceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProspectSource extends Model
{
    protected $fillable = ['name', 'slug', 'type'];

    protected function casts(): array
    {
        return ['type' => SourceType::class];
    }

    public function prospects(): HasMany
    {
        return $this->hasMany(Prospect::class);
    }
}
