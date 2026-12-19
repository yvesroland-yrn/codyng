<?php

namespace App\Ai\Tools;

use App\Models\User;

/**
 * Catalogue des outils de l'agent, filtré selon les permissions de l'utilisateur.
 */
class ToolRegistry
{
    public const TOOLS = [
        SearchProspectsTool::class,
        GetProspectTool::class,
        GetFollowupsDueTool::class,
        SearchProductsTool::class,
        GetDashboardStatsTool::class,
        ListCampaignsTool::class,
        DraftMessageTool::class,
        CreateProspectTool::class,
        UpdateProspectTool::class,
        ScheduleReminderTool::class,
        CreateCampaignTool::class,
    ];

    /** @return array<string, AgentTool> indexé par nom */
    public function forUser(User $user): array
    {
        $tools = [];
        foreach (self::TOOLS as $class) {
            $tool = app($class);
            if ($user->can($tool->permission())) {
                $tools[$tool->name()] = $tool;
            }
        }

        return $tools;
    }

    public function find(User $user, string $name): ?AgentTool
    {
        return $this->forUser($user)[$name] ?? null;
    }
}
