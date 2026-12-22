<?php

namespace App\Inbox\Drivers;

use App\Inbox\ChannelException;
use App\Inbox\IncomingMessage;
use App\Models\InboxChannel;
use App\Models\InboxConversation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Robot Telegram (Bot API). Le jeton est donné par @BotFather. */
class TelegramDriver implements ChannelDriver
{
    /** Longueur maximale d'un message Telegram. */
    private const MAX_LENGTH = 4096;

    public function connect(InboxChannel $channel): string
    {
        $me = $this->call($channel, 'getMe');
        $this->call($channel, 'setWebhook', [
            'url' => $channel->webhookUrl(),
            'secret_token' => $channel->credential('webhook_secret'),
            'allowed_updates' => ['message'],
        ]);

        return '@'.$me['username'];
    }

    public function disconnect(InboxChannel $channel): void
    {
        $this->call($channel, 'deleteWebhook');
    }

    public function send(InboxConversation $conversation, string $text): ?string
    {
        $id = null;
        foreach (mb_str_split($text, self::MAX_LENGTH) as $part) {
            $id = $this->call($conversation->channel, 'sendMessage', [
                'chat_id' => $conversation->external_id,
                'text' => $part,
            ])['message_id'] ?? null;
        }

        return $id !== null ? "out:{$id}" : null;
    }

    /** Affiche « écrit… » chez le client pendant que l'agent prépare sa réponse. */
    public function typing(InboxConversation $conversation): void
    {
        rescue(fn () => $this->call($conversation->channel, 'sendChatAction', [
            'chat_id' => $conversation->external_id, 'action' => 'typing',
        ]), report: false);
    }

    /** Seules les conversations privées sont traitées : jamais les groupes ni les autres robots. */
    public function parse(array $update): ?IncomingMessage
    {
        $message = $update['message'] ?? null;
        if (! is_array($message) || ($message['chat']['type'] ?? null) !== 'private' || ($message['from']['is_bot'] ?? false)) {
            return null;
        }

        $from = $message['from'] ?? [];
        // Numéro partagé par le bouton « contact » : fiable seulement si c'est le sien.
        $contact = $message['contact'] ?? null;
        $phone = $contact && ($contact['user_id'] ?? null) === ($from['id'] ?? false) ? '+'.ltrim($contact['phone_number'], '+') : null;

        return new IncomingMessage(
            contactId: (string) $message['chat']['id'],
            messageId: "in:{$message['message_id']}",
            text: $this->text($message, $phone),
            contactName: trim(($from['first_name'] ?? '').' '.($from['last_name'] ?? '')) ?: null,
            contactPhone: $phone,
            contactHandle: isset($from['username']) ? '@'.$from['username'] : null,
            sentAt: isset($message['date']) ? Carbon::createFromTimestamp($message['date']) : null,
        );
    }

    private function text(array $message, ?string $phone): string
    {
        $text = $message['text'] ?? $message['caption'] ?? '';
        if ($text === '/start' || str_starts_with($text, '/start ')) {
            return 'Bonjour';
        }
        $attachment = match (true) {
            isset($message['voice']), isset($message['audio']) => '[Message vocal]',
            isset($message['photo']) => '[Photo]',
            isset($message['video']), isset($message['video_note']) => '[Vidéo]',
            isset($message['document']) => '[Document]',
            isset($message['sticker']) => '[Autocollant]',
            isset($message['contact']) => '[Contact'.($phone ? " : {$phone}" : '').']',
            isset($message['location']) => "[Position : {$message['location']['latitude']}, {$message['location']['longitude']}]",
            default => null,
        };

        return trim($attachment.' '.$text) ?: '[Message non pris en charge]';
    }

    /** L'adresse d'appel contient le jeton : aucune exception HTTP ne doit remonter telle quelle. */
    private function call(InboxChannel $channel, string $method, array $params = []): mixed
    {
        $token = (string) $channel->credential('token');
        if (! preg_match('/^\d+:[A-Za-z0-9_-]{30,}$/', $token)) {
            throw new ChannelException('Le jeton Telegram est incomplet. Copiez-le en entier depuis @BotFather.');
        }

        try {
            $response = Http::timeout(15)->connectTimeout(5)->asJson()
                ->post("https://api.telegram.org/bot{$token}/{$method}", $params ?: new \stdClass);
        } catch (Throwable) {
            throw new ChannelException('Telegram ne répond pas. Réessayez dans un instant.');
        }

        if ($response->json('ok') !== true) {
            throw new ChannelException(match ($response->status()) {
                401, 404 => 'Telegram refuse ce jeton. Vérifiez-le auprès de @BotFather.',
                403 => 'Ce client a bloqué le robot Telegram.',
                default => 'Erreur Telegram : '.mb_substr((string) $response->json('description', 'inconnue'), 0, 200),
            });
        }

        return $response->json('result');
    }
}
