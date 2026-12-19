<?php

namespace App\Ai;

use App\Ai\Data\AiRequest;
use App\Ai\Exceptions\AiException;
use App\Ai\Prompts\SystemPrompt;
use App\Ai\Tools\Presenters;
use App\Enums\InterestLevel;
use App\Enums\MessageTone;
use App\Enums\MessageType;
use App\Enums\ProspectStage;
use App\Models\Message;
use App\Models\Product;
use App\Models\Prospect;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Fonctions IA ponctuelles (hors conversation) : générateur de messages,
 * qualification d'un prospect et recommandation de produits.
 * Toutes s'appuient uniquement sur les données enregistrées et ne modifient
 * rien sans action de l'utilisateur (sauf l'enregistrement d'un brouillon).
 */
class AiAssistant
{
    public function __construct(
        private readonly AiGateway $gateway,
        private readonly ComplianceChecker $compliance,
    ) {}

    /**
     * @param  array{prospect_id?: ?int, product_id?: ?int, type: string, tone: string, context?: ?string, save?: bool}  $data
     */
    public function generateMessage(User $user, array $data): array
    {
        $prospect = null;
        if (! empty($data['prospect_id'])) {
            $prospect = Prospect::visibleTo($user)->findOrFail($data['prospect_id']);
            if (! $prospect->isContactable()) {
                throw ValidationException::withMessages(['prospect_id' => 'Ce prospect a demandé à ne plus être contacté : aucun message ne peut être préparé.']);
            }
        }
        $product = ! empty($data['product_id']) ? Product::with('category')->findOrFail($data['product_id']) : null;

        $type = MessageType::from($data['type']);
        $tone = MessageTone::from($data['tone']);

        $prompt = "Rédige un message WhatsApp de type « {$type->label()} » avec un ton « {$tone->label()} », signé par {$user->name}.\n"
            ."Contraintes : 60 à 120 mots, en français, naturel et respectueux, 1 ou 2 émojis maximum, une seule question ou invitation claire à la fin. "
            ."N'invente aucune information : utilise seulement les données ci-dessous. Aucune promesse de guérison ni allégation médicale. "
            ."Si une donnée manque (prix, prénom…), n'en mets pas.\n";
        if ($prospect) {
            $prompt .= "\nProspect (données enregistrées) : ".$this->json(Presenters::prospect($prospect));
        }
        if ($product) {
            $prompt .= "\nProduit (informations officielles) : ".$this->json(Presenters::product($product));
        }
        if (! empty($data['context'])) {
            $prompt .= "\nPrécisions de l'utilisateur : ".$data['context'];
        }
        $prompt .= "\n\nRéponds uniquement avec le texte du message, sans commentaire.";

        $response = $this->gateway->chat($user, new AiRequest(
            SystemPrompt::for($user),
            [['role' => 'user', 'content' => $prompt]],
            maxTokens: 4000,
            feature: 'message_generator',
        ));

        $body = trim((string) $response->text);
        if ($body === '') {
            throw new AiException('Le service IA n\'a pas renvoyé de message. Réessayez.');
        }
        $warnings = $this->compliance->check($body);

        $message = null;
        if ($data['save'] ?? true) {
            $message = Message::create([
                'user_id' => $user->id,
                'prospect_id' => $prospect?->id,
                'product_id' => $product?->id,
                'type' => $type,
                'tone' => $tone,
                'channel' => 'whatsapp',
                'body' => $body,
                'generated_by_ai' => true,
            ]);
        }

        return ['body' => $body, 'compliance_warnings' => $warnings, 'message' => $message];
    }

    /**
     * Suggestion de qualification : rien n'est appliqué, l'utilisateur décide.
     */
    public function qualify(User $user, Prospect $prospect): array
    {
        $prospect->loadMissing([
            'interactions' => fn ($q) => $q->latest('occurred_at')->limit(15),
            'notes' => fn ($q) => $q->latest()->limit(10),
        ]);

        $facts = [
            'prospect' => Presenters::prospect($prospect),
            'interactions' => $prospect->interactions->map(fn ($i) => [
                'date' => $i->occurred_at?->toDateString(),
                'type' => $i->type?->label(),
                'resume' => $i->summary,
                'resultat' => $i->outcome,
            ])->all(),
            'notes' => $prospect->notes->map(fn ($n) => ['date' => $n->created_at?->toDateString(), 'texte' => $n->body])->all(),
        ];

        $prompt = "Évalue le niveau d'intérêt de ce prospect à partir UNIQUEMENT des faits enregistrés ci-dessous.\n"
            .$this->json($facts)
            ."\n\nRéponds uniquement en JSON avec les clés : "
            .'"interest_level" (un de '.implode(', ', InterestLevel::values()).', ou null si les faits sont insuffisants), '
            .'"suggested_stage" (un de '.implode(', ', ProspectStage::values()).' ou null), '
            .'"reasons" (liste de faits enregistrés qui justifient), '
            .'"inferences" (ce que tu en déduis, présenté comme hypothèse), '
            .'"unknowns" (informations manquantes utiles), '
            .'"next_action" (prochaine action concrète, ou null si le prospect n\'est pas contactable).';

        $data = $this->askJson($user, $prompt, 'qualification');

        $level = InterestLevel::tryFrom((string) ($data['interest_level'] ?? ''));
        $stage = ProspectStage::tryFrom((string) ($data['suggested_stage'] ?? ''));

        return [
            'prospect_id' => $prospect->id,
            'interest_level' => $level ? ['value' => $level->value, 'label' => $level->label()] : null,
            'suggested_stage' => $stage ? ['value' => $stage->value, 'label' => $stage->label()] : null,
            'reasons' => $this->strings($data['reasons'] ?? []),
            'inferences' => $this->strings($data['inferences'] ?? []),
            'unknowns' => $this->strings($data['unknowns'] ?? []),
            'next_action' => $prospect->isContactable() ? ($data['next_action'] ?? null) : null,
            'applied' => false,
        ];
    }

    /**
     * Recommande des produits du catalogue officiel selon des besoins exprimés.
     */
    public function recommend(User $user, string $needs, ?Prospect $prospect = null): array
    {
        $products = Product::with('category')->available()->orderBy('name')->limit(80)->get();
        if ($products->isEmpty()) {
            return ['recommendations' => [], 'note' => 'Le catalogue est vide : ajoutez les produits officiels avant de demander une recommandation.'];
        }

        $catalog = $products->map(fn (Product $p) => Presenters::product($p))->values()->all();
        $prompt = "Besoins exprimés : {$needs}\n"
            .($prospect ? 'Prospect : '.$this->json(Presenters::prospect($prospect))."\n" : '')
            ."Catalogue officiel disponible : ".$this->json($catalog)
            ."\n\nChoisis au plus 3 produits de ce catalogue qui correspondent aux besoins, en t'appuyant uniquement sur leurs informations officielles. "
            ."Aucune allégation médicale. Si aucun produit ne convient ou si le besoin relève de la santé, dis-le dans \"note\". "
            .'Réponds uniquement en JSON : {"recommendations":[{"product_id":int,"reason":string}],"note":string|null}.';

        $data = $this->askJson($user, $prompt, 'recommendation');

        $byId = $products->keyBy('id');
        $recommendations = collect($data['recommendations'] ?? [])
            ->filter(fn ($r) => is_array($r) && isset($r['product_id']) && $byId->has((int) $r['product_id']))
            ->unique('product_id')
            ->take(3)
            ->map(function ($r) use ($byId) {
                $p = $byId[(int) $r['product_id']];
                $reason = (string) ($r['reason'] ?? '');

                return [
                    'product' => ['id' => $p->id, 'name' => $p->name, 'price' => $p->price !== null ? (float) $p->price : null, 'currency' => $p->currency],
                    'reason' => $reason,
                    'compliance_warnings' => $this->compliance->check($reason),
                ];
            })->values()->all();

        return ['recommendations' => $recommendations, 'note' => $data['note'] ?? null];
    }

    private function askJson(User $user, string $prompt, string $feature): array
    {
        $response = $this->gateway->chat($user, new AiRequest(
            SystemPrompt::for($user),
            [['role' => 'user', 'content' => $prompt]],
            maxTokens: 4000,
            feature: $feature,
        ));

        $text = (string) $response->text;
        if (preg_match('/\{.*\}/s', $text, $m)) {
            $data = json_decode($m[0], true);
            if (is_array($data)) {
                return $data;
            }
        }

        throw new AiException('Réponse du service IA illisible. Réessayez.');
    }

    private function strings(mixed $value): array
    {
        return array_values(array_filter(array_map(
            fn ($v) => is_scalar($v) ? trim((string) $v) : null,
            is_array($value) ? $value : [$value]
        ), fn ($v) => $v !== null && $v !== ''));
    }

    private function json(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
