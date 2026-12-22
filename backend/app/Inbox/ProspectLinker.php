<?php

namespace App\Inbox;

use App\Models\InboxConversation;
use App\Models\Prospect;
use App\Models\ProspectSource;
use App\Services\DuplicateDetector;
use App\Services\ProspectService;
use Illuminate\Support\Str;

/**
 * Rattache une conversation à une fiche prospect, au moment où le client
 * donne ses coordonnées pour commander ou prendre rendez-vous.
 */
class ProspectLinker
{
    public function __construct(
        private readonly ProspectService $prospects,
        private readonly DuplicateDetector $duplicates,
    ) {}

    public function link(InboxConversation $conversation, string $name, string $phone): Prospect
    {
        $owner = $conversation->loadMissing('user')->user;
        // Le numéro donné prime : un client peut commander pour une autre personne.
        $prospect = $this->duplicates->findFor($owner, $phone, null)->first();
        if ($prospect?->trashed()) {
            $prospect->restore();
        }

        if (! $prospect) {
            [$first, $last] = array_pad(explode(' ', Str::squish($name), 2), 2, null);
            $prospect = $this->prospects->create($owner, [
                'first_name' => Str::limit($first, 100, ''),
                'last_name' => $last ? Str::limit($last, 100, '') : null,
                'phone' => $phone,
                'prospect_source_id' => ProspectSource::firstOrCreate(
                    ['slug' => 'message-entrant'],
                    ['name' => 'Message reçu (agent client)', 'type' => 'form'],
                )->id,
            ]);
        }

        $conversation->update(['prospect_id' => $prospect->id, 'contact_phone' => $conversation->contact_phone ?: $phone]);

        return $prospect;
    }
}
