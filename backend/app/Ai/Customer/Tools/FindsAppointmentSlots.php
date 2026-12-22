<?php

namespace App\Ai\Customer\Tools;

use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Inbox\BusinessProfile;
use App\Models\InboxConversation;
use App\Models\ProspectReminder;
use Illuminate\Support\Carbon;

/** Créneaux libres du responsable : horaires réglés, moins les rendez-vous déjà pris. */
trait FindsAppointmentSlots
{
    /** @return list<Carbon> */
    protected function freeSlots(InboxConversation $conversation, Carbon $day): array
    {
        $profile = BusinessProfile::load();
        $slots = $profile->appointmentSlots($day);
        if ($slots === []) {
            return [];
        }

        $minutes = (int) $profile->get('appointment_minutes');
        $taken = ProspectReminder::where('user_id', $conversation->user_id)
            ->where('status', ReminderStatus::Pending)
            ->where('type', ReminderType::Meeting)
            ->whereBetween('due_at', [$slots[0]->copy()->subMinutes($minutes)->utc(), end($slots)->copy()->addMinutes($minutes)->utc()])
            ->pluck('due_at');

        return array_values(array_filter($slots, fn (Carbon $slot) => $taken->every(
            fn ($due) => abs($due->diffInMinutes($slot)) >= $minutes
        )));
    }
}
