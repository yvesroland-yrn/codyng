<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppSetting extends Model
{
    protected $fillable = ['user_id', 'key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Valeur d'un paramètre : celui de l'utilisateur, sinon le global, sinon $default. */
    public static function getValue(string $key, mixed $default = null, ?int $userId = null): mixed
    {
        $settings = static::query()
            ->where('key', $key)
            ->where(fn ($q) => $q->whereNull('user_id')->when($userId, fn ($q) => $q->orWhere('user_id', $userId)))
            ->get();

        $setting = $settings->firstWhere('user_id', $userId) ?? $settings->firstWhere('user_id', null);

        return $setting?->value ?? $default;
    }
}
