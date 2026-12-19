<?php

namespace App\Ai\Tools;

use App\Models\ProspectSource;
use App\Models\User;
use App\Services\DuplicateDetector;
use App\Services\ProspectService;

class CreateProspectTool extends AgentTool
{
    public function __construct(
        private readonly ProspectService $prospects,
        private readonly DuplicateDetector $duplicates,
    ) {}

    public function name(): string
    {
        return 'create_prospect';
    }

    public function description(): string
    {
        return "Propose la création d'une fiche prospect à partir d'informations fournies par l'utilisateur (jamais inventées). Nécessite la confirmation de l'utilisateur. Un doublon (même téléphone ou e-mail) est refusé.";
    }

    public function requiresConfirmation(): bool
    {
        return true;
    }

    public function permission(): string
    {
        return 'prospects.manage';
    }

    public function parameters(): array
    {
        return ['properties' => [
            'first_name' => ['type' => 'string'],
            'last_name' => ['type' => 'string'],
            'phone' => ['type' => 'string'],
            'email' => ['type' => 'string'],
            'city' => ['type' => 'string'],
            'profession' => ['type' => 'string'],
            'interests' => ['type' => 'array', 'items' => ['type' => 'string']],
            'needs' => ['type' => 'string'],
        ], 'required' => ['first_name']];
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:32', 'required_without:email'],
            'email' => ['nullable', 'email', 'max:190'],
            'city' => ['nullable', 'string', 'max:120'],
            'profession' => ['nullable', 'string', 'max:120'],
            'interests' => ['nullable', 'array', 'max:20'],
            'interests.*' => ['string', 'max:60'],
            'needs' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** Vérifié dès la proposition, pour éviter une confirmation inutile. */
    public function precheck(User $user, array $input): ?string
    {
        $found = $this->duplicates->findFor($user, $input['phone'] ?? null, $input['email'] ?? null);

        return $found->isNotEmpty()
            ? 'Ce contact existe déjà : '.$found->map(fn ($p) => "#{$p->id} {$p->full_name}")->join(', ')
            : null;
    }

    public function summarize(User $user, array $input): string
    {
        return 'Créer le prospect '.trim(($input['first_name'] ?? '').' '.($input['last_name'] ?? ''))
            .(! empty($input['phone']) ? " ({$input['phone']})" : '')
            .(! empty($input['city']) ? " à {$input['city']}" : '');
    }

    public function execute(User $user, array $input): array
    {
        $source = ProspectSource::where('type', 'manual')->value('id');
        $p = $this->prospects->create($user, $input + ['prospect_source_id' => $source]);

        return ['prospect_id' => $p->id, 'message' => "Prospect {$p->full_name} créé."];
    }
}
