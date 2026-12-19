<?php

namespace App\Ai\Tools;

use App\Models\Product;
use App\Models\Prospect;

/** Représentation compacte des données renvoyées au modèle. */
final class Presenters
{
    public static function prospect(Prospect $p): array
    {
        return [
            'id' => $p->id,
            'nom' => $p->full_name,
            'telephone' => $p->phone,
            'ville' => $p->city,
            'profession' => $p->profession,
            'centres_interet' => $p->interests ?? [],
            'besoins' => $p->needs,
            'etape' => $p->stage?->label(),
            'niveau_interet' => $p->interest_level?->label(),
            'justification_interet' => $p->interest_reason,
            'contactable' => $p->isContactable(),
            'dernier_contact' => $p->last_contacted_at?->toDateString(),
            'prochaine_relance' => $p->next_follow_up_at?->toDateTimeString(),
            'ajoute_le' => $p->created_at?->toDateString(),
        ];
    }

    public static function product(Product $p): array
    {
        return [
            'id' => $p->id,
            'reference' => $p->reference,
            'nom' => $p->name,
            'categorie' => $p->category?->name,
            'description_officielle' => $p->description,
            'composition_officielle' => $p->composition,
            'format' => $p->format,
            'prix' => $p->price !== null ? (float) $p->price.' '.$p->currency : 'non renseigné',
            'disponible' => $p->is_available,
            'arguments_autorises' => $p->selling_points ?? [],
            'utilisation_officielle' => $p->usage_instructions,
        ];
    }
}
