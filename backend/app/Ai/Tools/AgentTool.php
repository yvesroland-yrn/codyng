<?php

namespace App\Ai\Tools;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Outil interne mis à disposition de l'agent. Chaque outil :
 *  - décrit ses paramètres (schéma JSON envoyé au modèle) ;
 *  - valide ses entrées avec les règles Laravel ;
 *  - s'exécute avec les droits de l'utilisateur connecté (jamais plus).
 * Les outils d'écriture exigent une confirmation avant exécution.
 */
abstract class AgentTool
{
    abstract public function name(): string;

    abstract public function description(): string;

    /** Schéma JSON des paramètres. */
    abstract public function parameters(): array;

    /** Règles de validation Laravel des paramètres. */
    abstract public function rules(): array;

    /** @return array<string, mixed> résultat sérialisable renvoyé au modèle */
    abstract public function execute(User $user, array $input): array;

    public function requiresConfirmation(): bool
    {
        return false;
    }

    public function permission(): string
    {
        return 'ai.use';
    }

    /** Phrase affichée sur la carte de confirmation. */
    public function summarize(User $user, array $input): string
    {
        return $this->name();
    }

    /** @throws ValidationException */
    public function validate(array $input): array
    {
        return Validator::make($input, $this->rules())->validate();
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => $this->description(),
            'parameters' => ['type' => 'object'] + $this->parameters(),
        ];
    }
}
