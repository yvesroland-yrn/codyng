<?php

namespace App\Notifications;

use App\Models\ProspectReminder;
use App\Notifications\Channels\FcmChannel;
use App\Services\Push\FcmClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Rappel d'une relance arrivée à échéance. Stockée en base (écran
 * Notifications) et envoyée en push (FCM) quand Firebase est configuré.
 */
class ReminderDueNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ProspectReminder $reminder) {}

    public function via(object $notifiable): array
    {
        return app(FcmClient::class)->isConfigured() ? ['database', FcmChannel::class] : ['database'];
    }

    /** @return array{title: string, body: string, data: array<string, scalar|null>} */
    public function toFcm(object $notifiable): array
    {
        $payload = $this->toArray($notifiable);

        return [
            'title' => $payload['title'],
            'body' => $payload['body'],
            'data' => [
                'kind' => $payload['kind'],
                'reminder_id' => $payload['reminder_id'],
                'prospect_id' => $payload['prospect_id'],
            ],
        ];
    }

    public function toArray(object $notifiable): array
    {
        $p = $this->reminder->prospect;

        return [
            'kind' => 'reminder_due',
            'title' => 'Relance à faire',
            'body' => trim("{$this->reminder->type->label()} : {$p->full_name}".($this->reminder->note ? " — {$this->reminder->note}" : '')),
            'reminder_id' => $this->reminder->id,
            'prospect_id' => $p->id,
            'due_at' => $this->reminder->due_at->toIso8601String(),
        ];
    }
}
