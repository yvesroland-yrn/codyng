<?php

namespace App\Console\Commands;

use App\Enums\ReminderStatus;
use App\Models\ProspectReminder;
use App\Notifications\ReminderDueNotification;
use Illuminate\Console\Command;

/**
 * Envoie une notification pour chaque relance arrivée à échéance.
 * Planifiée toutes les 5 minutes (routes/console.php). Les relances de
 * prospects devenus non contactables sont suspendues au lieu d'être notifiées.
 */
class NotifyDueReminders extends Command
{
    protected $signature = 'codyng:notify-due-reminders';

    protected $description = 'Notifie les relances commerciales arrivées à échéance';

    public function handle(): int
    {
        $sent = 0;
        $suspended = 0;

        ProspectReminder::with(['prospect', 'user'])
            ->where('status', ReminderStatus::Pending->value)
            ->whereNull('notified_at')
            ->where('due_at', '<=', now()->addMinutes(5))
            ->chunkById(200, function ($reminders) use (&$sent, &$suspended) {
                foreach ($reminders as $reminder) {
                    if (! $reminder->prospect || ! $reminder->prospect->isContactable()) {
                        $reminder->update(['status' => ReminderStatus::Suspended]);
                        $suspended++;

                        continue;
                    }
                    $reminder->user?->notify(new ReminderDueNotification($reminder));
                    $reminder->update(['notified_at' => now()]);
                    $sent++;
                }
            });

        $this->info("{$sent} notification(s) envoyée(s), {$suspended} relance(s) suspendue(s).");

        return self::SUCCESS;
    }
}
