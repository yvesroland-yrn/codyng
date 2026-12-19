<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;

/**
 * Journalisation des actions sensibles. Ne jamais y écrire de secret
 * (mot de passe, clé API, jeton).
 */
class ActivityLogger
{
    public function log(string $action, ?Model $subject = null, array $properties = [], ?User $user = null): ActivityLog
    {
        $user ??= auth()->user();

        return ActivityLog::create([
            'user_id' => $user?->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'properties' => $properties ?: null,
            'ip' => Request::ip(),
            'user_agent' => mb_substr((string) Request::userAgent(), 0, 255),
        ]);
    }
}
