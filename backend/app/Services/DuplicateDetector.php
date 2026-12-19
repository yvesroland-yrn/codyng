<?php

namespace App\Services;

use App\Models\Prospect;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Détection des doublons de prospects pour un même propriétaire :
 * même téléphone normalisé, ou même e-mail (insensible à la casse).
 */
class DuplicateDetector
{
    public function __construct(private readonly PhoneNormalizer $phones) {}

    /**
     * @return Collection<int, Prospect>
     */
    public function findFor(User $owner, ?string $phone, ?string $email, string $country = 'CI', ?int $ignoreId = null): Collection
    {
        $normalized = $this->phones->normalize($phone, $country);
        $email = $email ? mb_strtolower(trim($email)) : null;

        if (! $normalized && ! $email) {
            return collect();
        }

        return Prospect::withTrashed()
            ->where('user_id', $owner->id)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where(function ($q) use ($normalized, $email) {
                if ($normalized) {
                    $q->orWhere('phone_normalized', $normalized);
                }
                if ($email) {
                    $q->orWhereRaw('LOWER(email) = ?', [$email]);
                }
            })
            ->get();
    }
}
