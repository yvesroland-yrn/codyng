<?php

namespace App\Inbox;

use App\Ai\Customer\CustomerAgent;
use App\Inbox\Drivers\EmailDriver;
use App\Inbox\Drivers\TelegramDriver;
use App\Models\InboxChannel;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\User;
use App\Notifications\CustomerActivityNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Boîte de réception : enregistre les messages des clients, fait répondre
 * l'agent, et envoie les réponses des conseillers.
 *
 * L'agent ne fait que répondre à un client qui vient d'écrire ; il n'écrit
 * jamais le premier.
 */
class InboxService
{
    private const LOCK_SECONDS = 280;

    private const HANDOVER_TEXT = 'Merci pour votre message ! Un conseiller va vous répondre dès que possible.';

    public function __construct(
        private readonly ChannelDrivers $drivers,
        private readonly CustomerAgent $agent,
    ) {}

    /**
     * Enregistre un message reçu. Renvoie null s'il avait déjà été traité ;
     * une nouvelle livraison d'un message resté sans réponse relance l'agent.
     */
    public function receive(InboxChannel $channel, IncomingMessage $incoming): ?InboxConversation
    {
        return DB::transaction(function () use ($channel, $incoming) {
            $conversation = $this->conversationFor($channel, $incoming);
            $message = $conversation->messages()->createOrFirst(
                ['external_id' => $incoming->messageId],
                [
                    'author' => InboxMessage::CUSTOMER,
                    'body' => Str::limit($incoming->text, 10000),
                    'status' => 'received',
                ],
            );
            if (! $message->wasRecentlyCreated) {
                return $message->processed_at ? null : $conversation;
            }

            $at = $incoming->sentAt ?? now();
            $conversation->fill(array_filter([
                'contact_name' => $incoming->contactName ? Str::limit($incoming->contactName, 160, '') : null,
                'contact_phone' => $incoming->contactPhone,
                'contact_handle' => $incoming->contactHandle,
                'alt_external_id' => $incoming->altContactId,
                'subject' => $incoming->subject ? Str::limit($incoming->subject, 250) : null,
            ]))->fill([
                'last_message_preview' => Str::limit(Str::squish($incoming->text), 190),
                'last_message_at' => max($at, $conversation->last_message_at ?? $at),
                'last_inbound_at' => max($at, $conversation->last_inbound_at ?? $at),
                'unread_count' => $conversation->unread_count + 1,
            ])->save();

            return $conversation;
        });
    }

    /**
     * Fait répondre l'agent aux messages en attente d'une conversation.
     * Un seul traitement à la fois : si le client écrit pendant que l'agent
     * répond, le traitement en cours prend aussi les nouveaux messages.
     */
    public function answerPending(InboxConversation $conversation): void
    {
        do {
            $lock = Cache::lock("inbox:conversation:{$conversation->id}", self::LOCK_SECONDS);
            if (! $lock->get()) {
                return;
            }
            try {
                $this->answerOnce($conversation->refresh()->load('channel.user'));
            } finally {
                $lock->release();
            }
        } while ($conversation->messages()->awaitingAgent()->exists());
    }

    /** Réponse écrite par un conseiller : l'agent se met en pause dans cette conversation. */
    public function replyAsHuman(InboxConversation $conversation, User $author, string $text): InboxMessage
    {
        $message = $this->deliver($conversation, $text, InboxMessage::HUMAN, $author);
        if ($message->status === 'sent') {
            $conversation->update([
                'agent_enabled' => false,
                'needs_human' => false,
                'needs_human_reason' => null,
                'unread_count' => 0,
            ]);
            // Ce que le conseiller vient de traiter ne doit pas être repris ensuite par l'agent.
            $conversation->messages()->awaitingAgent()->where('id', '<', $message->id)->update(['processed_at' => now()]);
        }

        return $message;
    }

    /** Signale au responsable qu'une personne doit prendre le relais. */
    public function requestHuman(InboxConversation $conversation, string $reason): void
    {
        $alreadyWaiting = $conversation->needs_human;
        $conversation->update(['needs_human' => true, 'needs_human_reason' => Str::limit($reason, 290)]);
        if (! $alreadyWaiting) {
            $this->notifyOwner($conversation, 'needs_human', 'Un client attend votre réponse', "{$conversation->display_name} : {$reason}");
        }
    }

    public function notifyOwner(InboxConversation $conversation, string $kind, string $title, string $body): void
    {
        // Une notification en échec ne doit jamais empêcher de répondre au client.
        rescue(fn () => $conversation->loadMissing('user')->user?->notify(
            new CustomerActivityNotification($kind, $title, $body, $conversation->id)
        ));
    }

    /** Relève les nouveaux e-mails d'un canal. Renvoie le nombre de messages ajoutés. */
    public function syncEmail(InboxChannel $channel): int
    {
        $lock = Cache::lock("inbox:email:{$channel->id}", 120);
        if (! $lock->get()) {
            return 0;
        }

        try {
            /** @var EmailDriver $driver */
            $driver = $this->drivers->for($channel->type);
            $result = $driver->fetch($channel);
            $added = 0;
            foreach ($result['messages'] as $incoming) {
                if ($conversation = $this->receive($channel, $incoming)) {
                    $added++;
                    $conversation->messages()->awaitingAgent()->update(['processed_at' => now()]);
                }
            }
            $channel->update(['sync_state' => $result['state'], 'last_synced_at' => now(), 'last_error' => null]);

            return $added;
        } catch (ChannelException $e) {
            $channel->update(['last_error' => $e->getMessage(), 'last_synced_at' => now()]);

            return 0;
        } finally {
            $lock->release();
        }
    }

    private function conversationFor(InboxChannel $channel, IncomingMessage $incoming): InboxConversation
    {
        $existing = $channel->conversations()->where('external_id', $incoming->contactId)->first()
            ?? ($incoming->altContactId
                ? $channel->conversations()->where('alt_external_id', $incoming->altContactId)->first()
                : null);

        $conversation = $existing ?? $channel->conversations()->createOrFirst(
            ['external_id' => $incoming->contactId],
            ['user_id' => $channel->user_id],
        );

        // Verrou de ligne : deux messages simultanés ne perdent pas un « non lu ».
        return InboxConversation::lockForUpdate()->findOrFail($conversation->id);
    }

    private function answerOnce(InboxConversation $conversation): void
    {
        $lastId = $conversation->messages()->awaitingAgent()->max('id');
        if (! $lastId) {
            return;
        }

        if ($conversation->agentAnswers()) {
            $this->answer($conversation);
        }
        $conversation->messages()->awaitingAgent()->where('id', '<=', $lastId)->update(['processed_at' => now()]);
    }

    private function answer(InboxConversation $conversation): void
    {
        $limit = (int) config('codyng.ai.customer_daily_replies_per_conversation');
        $today = $conversation->messages()->where('author', InboxMessage::AGENT)->where('created_at', '>=', today())->count();
        if ($limit > 0 && $today >= $limit) {
            $this->handOver($conversation, "Limite de {$limit} réponses automatiques par jour atteinte.");

            return;
        }

        $driver = $this->drivers->for($conversation->channel->type);
        if ($driver instanceof TelegramDriver) {
            $driver->typing($conversation);
        }

        try {
            $text = $this->agent->reply($conversation);
        } catch (Throwable $e) {
            report($e);
            $this->handOver($conversation, 'L\'agent IA n\'a pas pu répondre : '.$e->getMessage());

            return;
        }

        $message = $this->deliver($conversation, $text, InboxMessage::AGENT);
        if ($message->status === 'failed') {
            $this->requestHuman($conversation, 'Réponse non envoyée : '.$message->error);
        }
    }

    /** Passe la main, en prévenant le client une seule fois par demi-journée. */
    private function handOver(InboxConversation $conversation, string $reason): void
    {
        $this->requestHuman($conversation, $reason);
        $told = $conversation->messages()->where('author', InboxMessage::AGENT)->where('body', self::HANDOVER_TEXT)
            ->where('created_at', '>=', now()->subHours(12))->exists();
        if (! $told) {
            $this->deliver($conversation, self::HANDOVER_TEXT, InboxMessage::AGENT);
        }
    }

    private function deliver(InboxConversation $conversation, string $text, string $author, ?User $by = null): InboxMessage
    {
        $externalId = null;
        $error = null;
        try {
            $externalId = $this->drivers->for($conversation->channel->type)->send($conversation, $text);
        } catch (ChannelException $e) {
            $error = $e->getMessage();
        }

        $message = $conversation->messages()->create([
            'author' => $author,
            'sent_by_user_id' => $by?->id,
            'external_id' => $externalId,
            'body' => $text,
            'status' => $error ? 'failed' : 'sent',
            'error' => $error,
        ]);
        $conversation->update(['last_message_preview' => Str::limit(Str::squish($text), 190), 'last_message_at' => now()]);

        return $message;
    }
}
