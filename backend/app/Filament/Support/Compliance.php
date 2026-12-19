<?php

namespace App\Filament\Support;

use App\Ai\ComplianceChecker;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Règle de validation des formulaires de l'administration : refuse les
 * allégations médicales et promesses de résultat (mêmes règles que pour
 * les messages générés par l'IA).
 */
final class Compliance implements ValidationRule
{
    public static function rule(): self
    {
        return new self;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $text = is_array($value) ? implode("\n", array_map('strval', $value)) : (string) $value;
        $warnings = app(ComplianceChecker::class)->check($text);
        if ($warnings !== []) {
            $fail(implode(' ', $warnings));
        }
    }
}
