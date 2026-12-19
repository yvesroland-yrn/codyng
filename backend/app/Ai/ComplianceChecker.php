<?php

namespace App\Ai;

use Illuminate\Support\Str;

/**
 * Contrôle de conformité des textes commerciaux générés : signale toute
 * formulation médicale ou promesse de résultat, interdite pour des produits
 * de bien-être. Le texte n'est pas modifié en silence : l'utilisateur voit
 * l'avertissement et peut régénérer ou corriger.
 */
class ComplianceChecker
{
    /** Motif (sans accents, minuscules) => explication. */
    private const RULES = [
        '/\b(guerit|guerir|guerison|guerira)\b/' => 'promesse de guérison',
        '/\b(soigne|soigner|soignera)\b/' => 'allégation de soin médical',
        '/\b(traite|traiter|traitement)\b.{0,30}\b(maladie|diabete|cancer|hypertension|infection|ulcere|asthme|vih|paludisme)\b/' => 'traitement d\'une maladie',
        '/\b(medicament|remede|therapeutique)\b/' => 'présentation comme médicament',
        '/\b(diabete|cancer|hypertension|vih|sida|paludisme|covid)\b/' => 'mention d\'une maladie',
        '/(\b(miracle|miraculeux|garanti|garantie|garantis|sans aucun risque)\b|100 ?%)/' => 'promesse de résultat garanti',
        '/\b(remplace|remplacer)\b.{0,25}\b(medecin|traitement|medicament)\b/' => 'substitution à un avis médical',
    ];

    /** @return list<string> avertissements en français (vide si conforme) */
    public function check(string $text): array
    {
        $normalized = Str::lower(Str::ascii($text));
        $warnings = [];
        foreach (self::RULES as $pattern => $label) {
            if (preg_match($pattern, $normalized)) {
                $warnings[] = "Formulation à éviter : {$label}.";
            }
        }

        return array_values(array_unique($warnings));
    }
}
