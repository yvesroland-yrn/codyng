<?php

namespace App\Ai\Tools;

use App\Ai\ComplianceChecker;
use App\Enums\MessageTone;
use App\Enums\MessageType;
use App\Models\Message;
use App\Models\Prospect;
use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * Enregistre un brouillon de message rédigé par l'agent. Rien n'est envoyé :
 * l'utilisateur le relit, le modifie, puis l'ouvre lui-même dans WhatsApp.
 */
class DraftMessageTool extends AgentTool
{
    public function __construct(private readonly ComplianceChecker $compliance) {}

    public function name(): string
    {
        return 'draft_message';
    }

    public function description(): string
    {
        return "Enregistre un brouillon de message commercial que tu as rédigé (WhatsApp par défaut), pour que l'utilisateur puisse le copier, le modifier ou l'ouvrir dans WhatsApp. N'envoie rien. Refusé si le prospect a demandé à ne plus être contacté.";
    }

    public function parameters(): array
    {
        return ['properties' => [
            'prospect_id' => ['type' => 'integer'],
            'product_id' => ['type' => 'integer'],
            'type' => ['type' => 'string', 'enum' => MessageType::values()],
            'tone' => ['type' => 'string', 'enum' => MessageTone::values()],
            'body' => ['type' => 'string', 'description' => 'Texte complet du message'],
        ], 'required' => ['type', 'tone', 'body']];
    }

    public function rules(): array
    {
        return [
            'prospect_id' => ['nullable', 'integer'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'type' => ['required', Rule::in(MessageType::values())],
            'tone' => ['required', Rule::in(MessageTone::values())],
            'body' => ['required', 'string', 'max:4000'],
        ];
    }

    public function execute(User $user, array $input): array
    {
        if (! empty($input['prospect_id'])) {
            $prospect = Prospect::ownedBy($user)->find($input['prospect_id']);
            if (! $prospect) {
                return ['error' => 'Prospect introuvable parmi vos prospects.'];
            }
            if (! $prospect->isContactable()) {
                return ['error' => 'Ce prospect a demandé à ne plus être contacté : aucun message possible.'];
            }
        }

        $message = Message::create([
            'user_id' => $user->id,
            'prospect_id' => $input['prospect_id'] ?? null,
            'product_id' => $input['product_id'] ?? null,
            'type' => $input['type'],
            'tone' => $input['tone'],
            'channel' => 'whatsapp',
            'body' => $input['body'],
            'generated_by_ai' => true,
        ]);

        $warnings = $this->compliance->check($input['body']);

        return [
            'message_id' => $message->id,
            'statut' => 'brouillon enregistré, non envoyé',
            'avertissements_conformite' => $warnings,
            'consigne' => $warnings ? 'Réécris le message sans ces formulations puis enregistre-le à nouveau.' : null,
        ];
    }
}
