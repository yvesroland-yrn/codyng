<?php

namespace App\Ai\Providers;

use App\Ai\Contracts\AiProviderDriver;
use App\Ai\Data\AiRequest;
use App\Ai\Data\AiResponse;
use App\Ai\Data\ToolCall;
use Illuminate\Support\Str;

/**
 * Fournisseur de démonstration et de test, sans appel externe ni coût.
 *
 * - En test : FakeProvider::queue([...]) programme les réponses exactes.
 * - En démo : un comportement simple et déterministe utilise les vrais
 *   outils (recherche de prospects, relances, produits, statistiques) puis
 *   résume les résultats, sans rien inventer.
 */
class FakeProvider implements AiProviderDriver
{
    /** @var list<AiResponse> */
    private static array $queue = [];

    /** @var list<AiRequest> */
    public static array $requests = [];

    /** @param list<AiResponse> $responses */
    public static function queue(array $responses): void
    {
        self::$queue = $responses;
        self::$requests = [];
    }

    public static function reset(): void
    {
        self::$queue = [];
        self::$requests = [];
    }

    public function chat(AiRequest $request): AiResponse
    {
        self::$requests[] = $request;
        if (self::$queue !== []) {
            return array_shift(self::$queue);
        }

        $messages = $request->messages;
        $last = end($messages) ?: ['role' => 'user', 'content' => ''];

        if ($last['role'] === 'tool') {
            return new AiResponse($this->summarize($request->messages), inputTokens: 0, outputTokens: 0);
        }

        if ($request->feature === 'qualification') {
            return new AiResponse(json_encode([
                'interest_level' => null,
                'suggested_stage' => null,
                'reasons' => [],
                'inferences' => [],
                'unknowns' => ['[Mode démonstration] Aucune analyse réelle : configurez un fournisseur IA.'],
                'next_action' => null,
            ], JSON_UNESCAPED_UNICODE));
        }

        if ($request->feature === 'recommendation') {
            return new AiResponse(json_encode([
                'recommendations' => [],
                'note' => '[Mode démonstration] Aucune recommandation réelle : configurez un fournisseur IA.',
            ], JSON_UNESCAPED_UNICODE));
        }

        if ($request->tools === []) {
            return new AiResponse('[Mode démonstration] Texte généré sans IA. Configurez Claude ou OpenAI dans l\'administration pour des réponses réelles.');
        }

        $q = Str::lower(Str::ascii((string) $last['content']));
        $tool = match (true) {
            Str::contains($q, ['relanc', 'contacter', 'aujourd']) => ['get_followups_due', []],
            Str::contains($q, ['produit', 'aloe', 'peau', 'catalogue']) => ['search_products', ['query' => Str::contains($q, 'aloe') ? 'aloe' : '']],
            Str::contains($q, ['resultat', 'statist', 'vente', 'chiffre']) => ['get_dashboard_stats', ['period' => 'month']],
            Str::contains($q, ['prospect']) => ['search_prospects', ['limit' => 10]],
            default => null,
        };

        if (! $tool) {
            return new AiResponse("[Mode démonstration] Je peux consulter vos prospects, vos relances, le catalogue et vos statistiques. Essayez : « Quels prospects dois-je contacter aujourd'hui ? »");
        }

        return new AiResponse(null, [new ToolCall('fake_'.Str::random(8), $tool[0], $tool[1])], stopReason: 'tool_use');
    }

    private function summarize(array $messages): string
    {
        $results = array_filter($messages, fn ($m) => $m['role'] === 'tool');
        $last = end($results);
        $data = json_decode($last['content'], true) ?? [];
        $count = $data['count'] ?? (isset($data['items']) ? count($data['items']) : null);

        return '[Mode démonstration] Résultat de « '.$last['name'].' »'
            .($count !== null ? " : {$count} élément(s) trouvé(s) dans vos données." : ' : données récupérées.')
            .' Configurez un fournisseur IA réel pour une analyse détaillée.';
    }
}
