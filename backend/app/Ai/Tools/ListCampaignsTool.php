<?php

namespace App\Ai\Tools;

use App\Models\User;
use App\Services\ReportService;

class ListCampaignsTool extends AgentTool
{
    public function __construct(private readonly ReportService $reports) {}

    public function name(): string
    {
        return 'list_campaigns';
    }

    public function description(): string
    {
        return 'Liste des campagnes de prospection avec leurs résultats réels (ciblés, contactés, convertis, taux de conversion, chiffre d\'affaires).';
    }

    public function parameters(): array
    {
        return ['properties' => []];
    }

    public function rules(): array
    {
        return [];
    }

    public function execute(User $user, array $input): array
    {
        $items = $this->reports->campaigns($user);

        return ['count' => count($items), 'items' => $items];
    }
}
