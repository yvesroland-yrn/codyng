<?php

namespace App\Inbox\Drivers;

use App\Inbox\ChannelException;
use App\Models\InboxChannel;
use App\Models\InboxConversation;

interface ChannelDriver
{
    /**
     * Vérifie les identifiants et branche le canal.
     *
     * @return string adresse publique (nom du robot, numéro, e-mail)
     *
     * @throws ChannelException
     */
    public function connect(InboxChannel $channel): string;

    /** Débranche le canal côté plateforme, si elle le permet. */
    public function disconnect(InboxChannel $channel): void;

    /**
     * Envoie un texte au client.
     *
     * @return string|null identifiant du message chez la plateforme
     *
     * @throws ChannelException
     */
    public function send(InboxConversation $conversation, string $text): ?string;
}
