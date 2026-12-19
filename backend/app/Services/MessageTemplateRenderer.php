<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Prospect;
use App\Models\User;

/**
 * Remplace les variables d'un modèle de message :
 * {prenom} {nom} {ville} {produit} {prix} {vendeur}.
 * Une variable sans valeur connue est retirée plutôt qu'inventée.
 */
class MessageTemplateRenderer
{
    public function render(string $body, User $sender, ?Prospect $prospect = null, ?Product $product = null): string
    {
        $vars = [
            '{prenom}' => $prospect?->first_name,
            '{nom}' => $prospect?->last_name,
            '{ville}' => $prospect?->city,
            '{produit}' => $product?->name,
            '{prix}' => $product?->price !== null && $product ? number_format((float) $product->price, 0, ',', ' ').' FCFA' : null,
            '{vendeur}' => $sender->name,
        ];

        $text = strtr($body, array_map(fn ($v) => (string) $v, $vars));

        // Nettoie les espaces doubles laissés par une variable vide.
        return trim(preg_replace('/[ \t]{2,}/', ' ', $text));
    }
}
