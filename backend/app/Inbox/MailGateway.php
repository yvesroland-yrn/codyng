<?php

namespace App\Inbox;

use App\Models\InboxChannel;
use DirectoryTree\ImapEngine\Mailbox;
use DirectoryTree\ImapEngine\MailboxInterface;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Mail;

/** Connexions IMAP et SMTP d'un canal e-mail (remplacé par un faux dans les tests). */
class MailGateway
{
    private const TIMEOUT = 15;

    public function mailbox(InboxChannel $channel): MailboxInterface
    {
        $port = (int) $channel->credential('imap_port', 993);

        return new Mailbox([
            'host' => $channel->credential('imap_host'),
            'port' => $port,
            'encryption' => $port === 143 ? 'starttls' : 'ssl',
            'username' => $channel->credential('email'),
            'password' => $channel->credential('password'),
            'timeout' => self::TIMEOUT,
        ]);
    }

    public function mailer(InboxChannel $channel): Mailer
    {
        $port = (int) $channel->credential('smtp_port', 465);

        return Mail::build([
            'transport' => 'smtp',
            'scheme' => $port === 465 ? 'smtps' : 'smtp',
            'host' => $channel->credential('smtp_host'),
            'port' => $port,
            // Jamais de mot de passe sur une connexion non chiffrée.
            'require_tls' => $port !== 465,
            'username' => $channel->credential('email'),
            'password' => $channel->credential('password'),
            'timeout' => self::TIMEOUT,
        ]);
    }
}
