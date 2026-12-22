<?php

namespace App\Ai;

use App\Ai\Customer\CustomerAgent;
use App\Ai\Exceptions\AiQuotaExceededException;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\AppSetting;
use App\Models\User;

/**
 * Limites de consommation : nombre de requêtes par jour et budget mensuel
 * (par utilisateur et par fournisseur). Réglables dans l'administration
 * via app_settings (ai.daily_requests_per_user, ai.monthly_budget_usd_per_user).
 */
class UsageGuard
{
    public function assertCanUse(User $user, AiProvider $provider, string $feature = 'chat'): void
    {
        // Les réponses aux clients ont leur propre compteur quotidien.
        $customer = $feature === CustomerAgent::FEATURE;
        $key = $customer ? 'customer_daily_requests_per_user' : 'daily_requests_per_user';
        $daily = (int) AppSetting::getValue("ai.{$key}", config("codyng.ai.{$key}"), $user->id);
        $today = AiUsageLog::where('user_id', $user->id)->where('created_at', '>=', today())
            ->where('feature', $customer ? '=' : '!=', CustomerAgent::FEATURE)->count();
        if ($daily > 0 && $today >= $daily) {
            throw new AiQuotaExceededException("Limite quotidienne de {$daily} demandes à l'IA atteinte. Elle se réinitialise demain.");
        }

        $userBudget = (float) AppSetting::getValue('ai.monthly_budget_usd_per_user', config('codyng.ai.monthly_budget_usd_per_user'), $user->id);
        if ($userBudget > 0 && $this->monthCost(['user_id' => $user->id]) >= $userBudget) {
            throw new AiQuotaExceededException('Votre budget IA du mois est atteint. Contactez votre administrateur.');
        }

        if ($provider->monthly_budget_usd !== null && (float) $provider->monthly_budget_usd > 0
            && $this->monthCost(['ai_provider_id' => $provider->id]) >= (float) $provider->monthly_budget_usd) {
            throw new AiQuotaExceededException("Le budget mensuel du fournisseur « {$provider->name} » est atteint.");
        }
    }

    public function monthCost(array $where): float
    {
        return (float) AiUsageLog::where($where)->where('created_at', '>=', now()->startOfMonth())->sum('cost_usd');
    }

    /** Résumé de consommation pour l'écran Paramètres. */
    public function summary(User $user): array
    {
        $month = AiUsageLog::where('user_id', $user->id)->where('created_at', '>=', now()->startOfMonth());

        return [
            'requests_today' => AiUsageLog::where('user_id', $user->id)->where('created_at', '>=', today())
                ->where('feature', '!=', CustomerAgent::FEATURE)->count(),
            'daily_limit' => (int) AppSetting::getValue('ai.daily_requests_per_user', config('codyng.ai.daily_requests_per_user'), $user->id),
            'requests_month' => (clone $month)->count(),
            'cost_month_usd' => round((float) (clone $month)->sum('cost_usd'), 4),
            'monthly_budget_usd' => (float) AppSetting::getValue('ai.monthly_budget_usd_per_user', config('codyng.ai.monthly_budget_usd_per_user'), $user->id),
        ];
    }
}
