<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Channel;
use App\Enums\InteractionType;
use App\Enums\MessageStatus;
use App\Enums\MessageTone;
use App\Enums\MessageType;
use App\Http\Controllers\Controller;
use App\Http\Resources\MessageResource;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Product;
use App\Models\Prospect;
use App\Services\MessageTemplateRenderer;
use App\Services\WhatsAppLinkBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Messages commerciaux préparés. Le serveur ne les envoie jamais :
 * il fournit le texte et le lien WhatsApp, et enregistre ce que
 * l'utilisateur déclare avoir fait (copié, ouvert, envoyé).
 */
class MessageController extends Controller
{
    public function __construct(
        private readonly MessageTemplateRenderer $renderer,
        private readonly WhatsAppLinkBuilder $whatsApp,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $f = $request->validate(['prospect_id' => ['nullable', 'integer'], 'campaign_id' => ['nullable', 'integer']]);

        return MessageResource::collection(
            Message::visibleTo($request->user())
                ->when($f['prospect_id'] ?? null, fn ($q, $v) => $q->where('prospect_id', $v))
                ->when($f['campaign_id'] ?? null, fn ($q, $v) => $q->where('campaign_id', $v))
                ->latest()->paginate(30)
        );
    }

    /** Remplit un modèle pour un prospect et un produit, sans rien enregistrer. */
    public function renderTemplate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'template_id' => ['required', 'integer', 'exists:message_templates,id'],
            'prospect_id' => ['nullable', 'integer', 'exists:prospects,id'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
        ]);
        $template = MessageTemplate::findOrFail($data['template_id']);
        abort_unless($template->user_id === null || $template->user_id === $request->user()->id, 403);
        $prospect = $this->ownedProspect($request, $data['prospect_id'] ?? null);
        $product = isset($data['product_id']) ? Product::find($data['product_id']) : null;

        return response()->json([
            'body' => $this->renderer->render($template->body, $request->user(), $prospect, $product),
            'type' => $template->type->value,
            'tone' => $template->tone->value,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'prospect_id' => ['nullable', 'integer', 'exists:prospects,id'],
            'campaign_id' => ['nullable', 'integer', 'exists:campaigns,id'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'type' => ['required', Rule::enum(MessageType::class)],
            'tone' => ['required', Rule::enum(MessageTone::class)],
            'channel' => ['sometimes', Rule::enum(Channel::class)],
            'body' => ['required', 'string', 'max:4000'],
        ]);
        $prospect = $this->ownedProspect($request, $data['prospect_id'] ?? null, true);
        if ($prospect && ! $prospect->isContactable()) {
            return response()->json(['message' => 'Ce prospect a demandé à ne plus être contacté.'], 422);
        }

        $message = Message::create([...$data, 'user_id' => $request->user()->id, 'generated_by_ai' => false]);

        return (new MessageResource($message))->response()->setStatusCode(201);
    }

    public function update(Request $request, Message $message): MessageResource
    {
        $this->authorizeMessage($request, $message);
        $message->update($request->validate([
            'body' => ['sometimes', 'string', 'max:4000'],
            'tone' => ['sometimes', Rule::enum(MessageTone::class)],
        ]));

        return new MessageResource($message);
    }

    /**
     * Lien WhatsApp prérempli. Marque le message « ouvert dans WhatsApp »
     * et trace une interaction « message préparé » sur la fiche.
     */
    public function whatsappLink(Request $request, Message $message): JsonResponse
    {
        $this->authorizeMessage($request, $message);
        abort_unless($message->prospect_id, 422, 'Ce message n\'est associé à aucun prospect.');
        $prospect = Prospect::findOrFail($message->prospect_id);

        $url = $this->whatsApp->forProspect($prospect, $message->body);

        if ($message->status === MessageStatus::Draft || $message->status === MessageStatus::Copied) {
            $message->update(['status' => MessageStatus::OpenedWhatsapp]);
        }
        $prospect->interactions()->create([
            'user_id' => $request->user()->id,
            'type' => InteractionType::MessagePrepared,
            'summary' => 'Message ouvert dans WhatsApp ('.$message->type->label().')',
            'occurred_at' => now(),
            'meta' => ['message_id' => $message->id],
        ]);

        return response()->json(['url' => $url, 'message' => new MessageResource($message)]);
    }

    /**
     * L'utilisateur déclare avoir copié ou envoyé le message.
     * « sent_confirmed » enregistre un contact WhatsApp sur la fiche.
     */
    public function updateStatus(Request $request, Message $message): MessageResource
    {
        $this->authorizeMessage($request, $message);
        $status = MessageStatus::from($request->validate([
            'status' => ['required', Rule::in([MessageStatus::Copied->value, MessageStatus::SentConfirmed->value])],
        ])['status']);

        $message->update(['status' => $status, 'sent_at' => $status === MessageStatus::SentConfirmed ? now() : $message->sent_at]);

        if ($status === MessageStatus::SentConfirmed && $message->prospect_id) {
            $prospect = Prospect::findOrFail($message->prospect_id);
            $prospect->interactions()->create([
                'user_id' => $request->user()->id,
                'type' => $message->channel === Channel::Whatsapp ? InteractionType::Whatsapp : InteractionType::Other,
                'summary' => 'Message envoyé : '.$message->type->label(),
                'occurred_at' => now(),
                'meta' => ['message_id' => $message->id],
            ]);
            $prospect->forceFill(['last_contacted_at' => now()])->save();
            if ($message->campaign_id) {
                $prospect->campaigns()->updateExistingPivot($message->campaign_id, ['status' => 'contacted', 'contacted_at' => now()]);
            }
        }

        return new MessageResource($message);
    }

    /** Lien WhatsApp direct vers un prospect, sans message enregistré. */
    public function prospectWhatsappLink(Request $request, Prospect $prospect): JsonResponse
    {
        $this->authorize('view', $prospect);
        $text = $request->validate(['text' => ['nullable', 'string', 'max:4000']])['text'] ?? null;

        return response()->json(['url' => $this->whatsApp->forProspect($prospect, $text)]);
    }

    private function ownedProspect(Request $request, ?int $id, bool $mustOwn = false): ?Prospect
    {
        if (! $id) {
            return null;
        }
        $prospect = Prospect::findOrFail($id);
        $this->authorize($mustOwn ? 'update' : 'view', $prospect);

        return $prospect;
    }

    private function authorizeMessage(Request $request, Message $message): void
    {
        abort_unless($message->user_id === $request->user()->id, 403);
    }
}
