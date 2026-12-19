<?php

namespace App\Models;

use App\Models\Concerns\OwnedByUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory, OwnedByUser, SoftDeletes;

    protected $fillable = ['user_id', 'name', 'phone', 'email', 'city', 'first_purchase_at'];

    protected function casts(): array
    {
        return ['first_purchase_at' => 'datetime'];
    }

    public function prospect(): HasOne
    {
        return $this->hasOne(Prospect::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Prospect::class, 'referred_by_customer_id');
    }
}
