<?php

namespace App\Notifications;

use App\Notifications\Channels\FcmChannel;
use App\Services\Push\FcmClient;
use Illuminate\Notifications\Notification;

/** Nouvelle commande, rendez-vous ou client en attente : prévient le responsable. */
class CustomerActivityNotification extends Notification
{
    public function __construct(
        public readonly string $kind,
        public readonly string $title,
        public readonly string $body,
        public readonly int $conversationId,
    ) {}

    public function via(object $notifiable): array
    {
        return app(FcmClient::class)->isConfigured() ? ['database', FcmChannel::class] : ['database'];
    }

    public function toFcm(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
            'data' => ['kind' => $this->kind, 'conversation_id' => $this->conversationId],
        ];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'title' => $this->title,
            'body' => $this->body,
            'conversation_id' => $this->conversationId,
        ];
    }
}
