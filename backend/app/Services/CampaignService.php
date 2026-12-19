<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\Prospect;
use App\Models\User;

class CampaignService
{
    /**
     * Ajoute des prospects à une campagne. Les prospects non contactables
     * ou qui n'appartiennent pas au propriétaire sont ignorés et signalés.
     *
     * @return array{added: int, skipped: list<array{id: int, reason: string}>}
     */
    public function addProspects(Campaign $campaign, array $prospectIds): array
    {
        $prospects = Prospect::whereIn('id', $prospectIds)->get()->keyBy('id');
        $added = 0;
        $skipped = [];

        foreach ($prospectIds as $id) {
            $p = $prospects[$id] ?? null;
            if (! $p || $p->user_id !== $campaign->user_id) {
                $skipped[] = ['id' => (int) $id, 'reason' => 'Prospect introuvable dans votre base.'];
            } elseif (! $p->isContactable()) {
                $skipped[] = ['id' => (int) $id, 'reason' => 'Prospect non contactable (refus, désinscription ou perdu).'];
            } else {
                $campaign->prospects()->syncWithoutDetaching([$p->id]);
                $added++;
            }
        }

        return ['added' => $added, 'skipped' => $skipped];
    }

    /** Résultats réels de la campagne, calculés depuis les données enregistrées. */
    public function results(Campaign $campaign): array
    {
        $statuses = $campaign->campaignProspects()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $targeted = (int) $statuses->sum();
        $converted = (int) ($statuses['converted'] ?? 0);
        $sales = $campaign->sales()->where('status', 'confirmed');

        return [
            'targeted' => $targeted,
            'contacted' => (int) (($statuses['contacted'] ?? 0) + ($statuses['interested'] ?? 0) + $converted + ($statuses['declined'] ?? 0)),
            'interested' => (int) ($statuses['interested'] ?? 0),
            'converted' => $converted,
            'declined' => (int) ($statuses['declined'] ?? 0),
            'conversion_rate' => $targeted ? round($converted / $targeted * 100, 1) : null,
            'sales_count' => (clone $sales)->count(),
            'revenue' => (float) (clone $sales)->sum('total_amount'),
            'messages_prepared' => $campaign->messages()->count(),
            'target_conversions' => $campaign->target_conversions,
        ];
    }
}
