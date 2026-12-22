<?php

namespace App\Http\Controllers;

use App\Enums\InboxChannelType;
use App\Inbox\Drivers\TelegramDriver;
use App\Inbox\Drivers\WhatsAppDriver;
use App\Inbox\InboxService;
use App\Models\InboxChannel;
use App\Models\InboxMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Messages envoyés par Telegram et WhatsApp. L'agent répond pendant la
 * requête : l'hébergement (Vercel) ne garantit aucun travail après la
 * réponse. Si la plateforme s'impatiente et renvoie le même message, il
 * est reconnu et ignoré.
 */
class InboxWebhookController extends Controller
{
    public function __construct(private readonly InboxService $inbox) {}

    public function telegram(Request $request, string $channel, TelegramDriver $driver): JsonResponse
    {
        $channel = $this->channel($channel, InboxChannelType::Telegram);
        abort_unless(hash_equals((string) $channel->credential('webhook_secret'), (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);

        if ($channel->is_active && ($message = $driver->parse($request->all()))) {
            $this->handle($channel, [$message]);
        }

        return response()->json(['ok' => true]);
    }

    /** Vérification de l'adresse par Meta, au moment du branchement. */
    public function verifyWhatsapp(Request $request, string $channel): Response
    {
        $channel = $this->channel($channel, InboxChannelType::Whatsapp);
        abort_unless($request->query('hub_mode') === 'subscribe'
            && hash_equals((string) $channel->credential('webhook_secret'), (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'))->header('Content-Type', 'text/plain');
    }

    public function whatsapp(Request $request, string $channel, WhatsAppDriver $driver): JsonResponse
    {
        $channel = $this->channel($channel, InboxChannelType::Whatsapp);
        abort_unless($driver->validSignature($channel, $request->getContent(), $request->header('X-Hub-Signature-256')), 403);

        $parsed = $driver->parse($channel, $request->all());
        foreach ($parsed['failures'] as $id => $error) {
            InboxMessage::where('external_id', $id)
                ->whereHas('conversation', fn ($q) => $q->where('inbox_channel_id', $channel->id))
                ->update(['status' => 'failed', 'error' => mb_substr($error, 0, 500)]);
        }
        if ($channel->is_active) {
            $this->handle($channel, $parsed['messages']);
        }

        return response()->json(['ok' => true]);
    }

    private function channel(string $uuid, InboxChannelType $type): InboxChannel
    {
        return InboxChannel::where('uuid', $uuid)->where('type', $type)->firstOrFail();
    }

    private function handle(InboxChannel $channel, array $messages): void
    {
        // Le travail va au bout même si la plateforme coupe la connexion.
        ignore_user_abort(true);
        set_time_limit(280);

        collect($messages)->map(fn ($message) => $this->inbox->receive($channel, $message))
            ->filter()->unique('id')
            ->each(fn ($conversation) => $this->inbox->answerPending($conversation));
    }
}
