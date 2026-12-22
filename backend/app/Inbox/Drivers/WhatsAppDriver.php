<?php

namespace App\Inbox\Drivers;

use App\Inbox\ChannelException;
use App\Inbox\IncomingMessage;
use App\Models\InboxChannel;
use App\Models\InboxConversation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Numéro WhatsApp Business (Cloud API officielle de Meta). */
class WhatsAppDriver implements ChannelDriver
{
    private const MAX_LENGTH = 4096;

    /** Le webhook lui-même se colle dans le tableau de bord Meta (adresse et code de vérification). */
    public function connect(InboxChannel $channel): string
    {
        $number = $this->call($channel, 'get', $channel->credential('phone_number_id'), ['fields' => 'display_phone_number']);
        $this->call($channel, 'post', $channel->credential('business_account_id').'/subscribed_apps');

        return (string) $number['display_phone_number'];
    }

    public function disconnect(InboxChannel $channel): void
    {
        $this->call($channel, 'delete', $channel->credential('business_account_id').'/subscribed_apps');
    }

    public function send(InboxConversation $conversation, string $text): ?string
    {
        if ($conversation->replyWindowClosed()) {
            throw new ChannelException('WhatsApp interdit de répondre plus de 24 heures après le dernier message du client. Attendez qu\'il réécrive.');
        }

        $id = null;
        // Depuis 2026, un client peut masquer son numéro : on lui répond alors par son identifiant.
        $to = ctype_digit($conversation->external_id)
            ? ['to' => $conversation->external_id]
            : ['recipient' => $conversation->external_id];
        foreach (mb_str_split($text, self::MAX_LENGTH) as $part) {
            $id = $this->call($conversation->channel, 'post', $conversation->channel->credential('phone_number_id').'/messages', [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                ...$to,
                'type' => 'text',
                'text' => ['body' => $part, 'preview_url' => false],
            ])['messages'][0]['id'] ?? null;
        }

        return $id;
    }

    /** Signature HMAC de Meta, calculée avec la clé secrète de l'application. */
    public function validSignature(InboxChannel $channel, string $payload, ?string $signature): bool
    {
        $secret = (string) $channel->credential('app_secret');

        return $secret !== '' && hash_equals('sha256='.hash_hmac('sha256', $payload, $secret), (string) $signature);
    }

    /**
     * @return array{messages: list<IncomingMessage>, failures: array<string, string>}
     */
    public function parse(InboxChannel $channel, array $payload): array
    {
        $messages = [];
        $failures = [];
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                if (($change['field'] ?? null) !== 'messages'
                    || (string) ($value['metadata']['phone_number_id'] ?? '') !== (string) $channel->credential('phone_number_id')) {
                    continue;
                }
                foreach ($value['messages'] ?? [] as $message) {
                    if ($parsed = $this->message($message, $value['contacts'] ?? [])) {
                        $messages[] = $parsed;
                    }
                }
                foreach ($value['statuses'] ?? [] as $status) {
                    if (($status['status'] ?? null) === 'failed') {
                        $failures[$status['id']] = (string) ($status['errors'][0]['title'] ?? 'Message non remis.');
                    }
                }
            }
        }

        return compact('messages', 'failures');
    }

    private function message(array $message, array $contacts): ?IncomingMessage
    {
        $phone = $message['from'] ?? null;
        $userId = $message['from_user_id'] ?? null;
        $type = $message['type'] ?? '';
        if ((! $phone && ! $userId) || ! isset($message['id']) || in_array($type, ['reaction', 'system'], true)) {
            return null;
        }
        $contact = collect($contacts)->first(fn ($c) => ($phone && ($c['wa_id'] ?? null) === $phone)
            || ($userId && ($c['user_id'] ?? null) === $userId)) ?? ($contacts[0] ?? []);

        $text = match ($type) {
            'text' => $message['text']['body'] ?? '',
            'button' => $message['button']['text'] ?? '',
            'interactive' => $message['interactive']['button_reply']['title'] ?? $message['interactive']['list_reply']['title'] ?? '',
            'audio' => '[Message vocal]',
            'image' => trim('[Photo] '.($message['image']['caption'] ?? '')),
            'video' => trim('[Vidéo] '.($message['video']['caption'] ?? '')),
            'document' => trim('[Document] '.($message['document']['caption'] ?? '')),
            'sticker' => '[Autocollant]',
            'location' => '[Position : '.($message['location']['latitude'] ?? '?').', '.($message['location']['longitude'] ?? '?').']',
            default => '',
        };

        return new IncomingMessage(
            contactId: (string) ($phone ?? $userId),
            messageId: (string) $message['id'],
            text: $text !== '' ? $text : '[Message non pris en charge]',
            contactName: $contact['profile']['name'] ?? null,
            contactPhone: $phone ? '+'.$phone : null,
            contactHandle: isset($contact['profile']['username']) ? '@'.$contact['profile']['username'] : null,
            altContactId: $userId,
            sentAt: isset($message['timestamp']) ? Carbon::createFromTimestamp((int) $message['timestamp']) : null,
        );
    }

    private function call(InboxChannel $channel, string $verb, string $path, array $params = []): array
    {
        try {
            $response = Http::timeout(15)->connectTimeout(5)
                ->withToken((string) $channel->credential('access_token'))
                ->{$verb}('https://graph.facebook.com/'.config('codyng.whatsapp.graph_version').'/'.$path, $params);
        } catch (Throwable) {
            throw new ChannelException('WhatsApp ne répond pas. Réessayez dans un instant.');
        }

        if ($response->failed()) {
            throw new ChannelException(match ($response->json('error.code')) {
                190 => 'Meta refuse le jeton d\'accès WhatsApp : il est expiré ou incomplet.',
                131047 => 'WhatsApp interdit de répondre plus de 24 heures après le dernier message du client.',
                default => 'Erreur WhatsApp : '.mb_substr((string) $response->json('error.message', 'inconnue'), 0, 250),
            });
        }

        return $response->json() ?? [];
    }
}
