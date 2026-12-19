<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Données commerciales appartenant à un utilisateur (colonne user_id).
 *
 * Le scope visibleTo() applique la règle de cloisonnement :
 * - super administrateur / administrateur : tout ;
 * - responsable commercial : ses données et celles de son équipe ;
 * - commercial / utilisateur : uniquement ses propres données.
 */
trait OwnedByUser
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->canSeeAllData()) {
            return $query;
        }

        return $query->whereIn($this->qualifyColumn('user_id'), $user->visibleUserIds());
    }

    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where($this->qualifyColumn('user_id'), $user->id);
    }
}
