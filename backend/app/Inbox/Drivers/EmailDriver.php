<?php

namespace App\Inbox\Drivers;

use App\Inbox\ChannelException;
use App\Inbox\IncomingMessage;
use App\Inbox\MailGateway;
use App\Models\InboxChannel;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use DirectoryTree\ImapEngine\MessageInterface;
use Illuminate\Mail\Message;
use Illuminate\Support\Str;
use Throwable;

/**
 * Boîte e-mail (IMAP pour lire, SMTP pour répondre). Les messages restent
 * non lus dans la boîte d'origine ; newsletters et envois automatiques sont ignorés.
 */
class EmailDriver implements ChannelDriver
{
    /** Première synchronisation : on ne reprend que les derniers jours. */
    private const FIRST_SYNC_DAYS = 7;

    private const BATCH = 25;

    private const MAX_BODY = 8000;

    public function __construct(private readonly MailGateway $mail) {}

    public function connect(InboxChannel $channel): string
    {
        $mailbox = null;
        try {
            $mailbox = $this->mail->mailbox($channel);
            $mailbox->folders()->findOrFail($this->folder($channel))->status();
        } catch (Throwable $e) {
            throw $this->friendly($e, 'Connexion à la boîte e-mail impossible. Vérifiez l\'adresse, le serveur et le mot de passe d\'application.');
        } finally {
            rescue(fn () => $mailbox?->disconnect(), report: false);
        }

        return (string) $channel->credential('email');
    }

    public function disconnect(InboxChannel $channel): void {}

    public function send(InboxConversation $conversation, string $text): ?string
    {
        $channel = $conversation->channel;
        $replyTo = $conversation->messages()->where('author', InboxMessage::CUSTOMER)->latest('id')->value('external_id');
        $id = Str::uuid().'@'.Str::after($channel->credential('email'), '@');

        try {
            $this->mail->mailer($channel)->raw($text, function (Message $message) use ($conversation, $channel, $replyTo, $id) {
                $message->from($channel->credential('email'), $channel->name)
                    ->to($conversation->external_id)
                    ->subject($this->replySubject($conversation->subject));
                $headers = $message->getSymfonyMessage()->getHeaders();
                $headers->addIdHeader('Message-ID', $id);
                if ($replyTo && ! str_starts_with($replyTo, 'uid:')) {
                    $headers->addIdHeader('In-Reply-To', $replyTo);
                    $headers->addIdHeader('References', $replyTo);
                }
            });
        } catch (Throwable $e) {
            throw $this->friendly($e, 'L\'e-mail n\'a pas pu être envoyé. Vérifiez les réglages du canal.');
        }

        return $id;
    }

    /**
     * Nouveaux messages depuis le dernier passage, du plus ancien au plus récent.
     *
     * @return array{messages: list<IncomingMessage>, state: array{uid_validity: int, last_uid: int}}
     */
    public function fetch(InboxChannel $channel): array
    {
        $mailbox = null;
        try {
            $mailbox = $this->mail->mailbox($channel);
            $folder = $mailbox->folders()->findOrFail($this->folder($channel));
            $validity = (int) ($folder->status()['UIDVALIDITY'] ?? 0);
            $state = $channel->sync_state ?? [];
            $lastUid = ($state['uid_validity'] ?? null) === $validity ? (int) $state['last_uid'] : 0;

            $query = $folder->messages()->withHeaders()->withBody()->leaveUnread()->limit(self::BATCH);
            $lastUid > 0
                ? $query->uid($lastUid + 1, INF)->oldest()
                : $query->since(now()->subDays(self::FIRST_SYNC_DAYS))->newest();

            $messages = [];
            foreach ($query->get()->sortBy(fn (MessageInterface $m) => $m->uid()) as $message) {
                // « n:* » renvoie toujours au moins le dernier message, même déjà lu.
                if ($message->uid() <= $lastUid) {
                    continue;
                }
                $lastUid = $message->uid();
                if ($parsed = rescue(fn () => $this->parse($channel, $message))) {
                    $messages[] = $parsed;
                }
            }

            return ['messages' => $messages, 'state' => ['uid_validity' => $validity, 'last_uid' => $lastUid]];
        } catch (Throwable $e) {
            throw $this->friendly($e, 'Lecture de la boîte e-mail impossible. Vérifiez les réglages du canal.');
        } finally {
            rescue(fn () => $mailbox?->disconnect(), report: false);
        }
    }

    public function parse(InboxChannel $channel, MessageInterface $message): ?IncomingMessage
    {
        $from = $message->from();
        $address = Str::lower($from?->email() ?? '');
        if ($address === '' || $address === Str::lower($channel->credential('email')) || $this->isAutomatic($message, $address)) {
            return null;
        }

        return new IncomingMessage(
            contactId: Str::limit($address, 190, ''),
            messageId: Str::limit(trim((string) $message->messageId(), '<> ') ?: "uid:{$message->uid()}", 190, ''),
            text: $this->body($message),
            contactName: $from->name() ?: null,
            contactHandle: $address,
            subject: $message->subject(),
            sentAt: $message->date(),
        );
    }

    private function isAutomatic(MessageInterface $message, string $address): bool
    {
        $autoSubmitted = Str::lower((string) $message->header('Auto-Submitted')?->getValue());
        $precedence = Str::lower((string) $message->header('Precedence')?->getValue());

        return $message->header('List-Unsubscribe') !== null
            || $message->header('List-Id') !== null
            || ($autoSubmitted !== '' && $autoSubmitted !== 'no')
            || in_array($precedence, ['bulk', 'list', 'junk'], true)
            || preg_match('/^(no-?reply|ne-?pas-?repondre|mailer-daemon|postmaster|notifications?)\b/', $address) === 1;
    }

    private function body(MessageInterface $message): string
    {
        $text = (string) $message->text();
        if (trim($text) === '') {
            $html = preg_replace(['#<(style|script|head)\b.*?</\1>#is', '#<(br|/p|/div|/tr|/li)\b[^>]*>#i'], ['', "\n"], (string) $message->html());
            $text = html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        $text = str_replace("\r", '', $text);
        // Retire l'historique cité par les messageries (« Le … a écrit : », lignes « > »).
        $text = preg_split('/^(Le .{5,200} a écrit\s*:|On .{5,200} wrote:|-{2,}\s*(Message d\'origine|Original Message).*)$/msu', $text)[0] ?? $text;
        $text = preg_replace(['/^>.*$/m', "/\n{3,}/"], ['', "\n\n"], $text);

        return Str::limit(trim((string) $text), self::MAX_BODY) ?: '[E-mail sans texte]';
    }

    private function folder(InboxChannel $channel): string
    {
        return $channel->credential('folder') ?: 'INBOX';
    }

    private function replySubject(?string $subject): string
    {
        $subject = trim((string) $subject) ?: 'Votre message';

        return preg_match('/^re\s*:/i', $subject) ? $subject : "Re: {$subject}";
    }

    /** Les erreurs des serveurs peuvent contenir l'identifiant : seul le type est journalisé. */
    private function friendly(Throwable $e, string $message): ChannelException
    {
        logger()->warning('Canal e-mail : '.$e::class);

        return new ChannelException($message);
    }
}
