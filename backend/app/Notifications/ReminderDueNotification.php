<?php

namespace App\Notifications;

use App\Models\ProspectReminder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Rappel d'une relance arrivée à échéance. Stockée en base (écran
 * Notifications) ; l'envoi push FCM s'ajoute quand Firebase est configuré.
 */
class ReminderDueNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ProspectReminder $reminder) {}

    public function via(object $notifiable): array
    {
        return ['database'];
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
