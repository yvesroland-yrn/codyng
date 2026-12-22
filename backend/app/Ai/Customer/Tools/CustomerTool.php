<?php

namespace App\Ai\Customer\Tools;

use App\Models\InboxConversation;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Outil de l'agent client. Il agit uniquement dans la conversation en
 * cours, et valide lui-même tout ce que le modèle lui transmet.
 */
abstract class CustomerTool
{
    abstract public function name(): string;

    abstract public function description(): string;

    /** @return array<string, mixed> résultat renvoyé au modèle */
    abstract public function execute(InboxConversation $conversation, array $input): array;

    /** Propriétés du schéma JSON. */
    public function properties(): array
    {
        return [];
    }

    /** @return list<string> */
    public function required(): array
    {
        return [];
    }

    /** Règles de validation Laravel. */
    public function rules(): array
    {
        return [];
    }

    /** L'outil modifie-t-il des données ? */
    public function writes(): bool
    {
        return false;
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
            'parameters' => array_filter([
                'type' => 'object',
                'properties' => $this->properties(),
                'required' => $this->required(),
            ]),
        ];
    }

    /** @throws ValidationException */
    protected function fail(string $message): never
    {
        throw ValidationException::withMessages(['input' => $message]);
    }
}
