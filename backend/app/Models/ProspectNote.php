<?php

namespace App\Models;

use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProspectNote extends Model
{
    use OwnedByUser;

    protected $fillable = ['prospect_id', 'user_id', 'body'];

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }
}
