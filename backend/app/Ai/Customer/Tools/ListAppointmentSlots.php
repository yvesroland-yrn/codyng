<?php

namespace App\Ai\Customer\Tools;

use App\Inbox\BusinessProfile;
use App\Models\InboxConversation;
use Illuminate\Support\Carbon;

class ListAppointmentSlots extends CustomerTool
{
    use FindsAppointmentSlots;

    private const DAYS = 7;

    public function name(): string
    {
        return 'list_appointment_slots';
    }

    public function description(): string
    {
        return 'Créneaux de rendez-vous libres sur sept jours, à partir d\'une date (aujourd\'hui par défaut).';
    }

    public function properties(): array
    {
        return ['from' => ['type' => 'string', 'description' => 'Date de départ, AAAA-MM-JJ']];
    }

    public function rules(): array
    {
        return ['from' => ['nullable', 'date_format:Y-m-d']];
    }

    public function execute(InboxConversation $conversation, array $input): array
    {
        if (! BusinessProfile::load()->get('appointments_enabled')) {
            $this->fail('Les rendez-vous en ligne ne sont pas activés : passe la main à un conseiller.');
        }

        $day = Carbon::parse($input['from'] ?? 'today', BusinessProfile::timezone())->max(today(BusinessProfile::timezone()));
        $free = [];
        for ($i = 0; $i < self::DAYS; $i++, $day = $day->copy()->addDay()) {
            if ($slots = $this->freeSlots($conversation, $day)) {
                $free[$day->locale('fr')->isoFormat('dddd D MMMM').' ('.$day->toDateString().')'] = array_map(fn (Carbon $s) => $s->format('H:i'), $slots);
            }
        }

        return $free ? ['creneaux_libres' => $free] : ['creneaux_libres' => [], 'info' => 'Aucun créneau libre sur ces sept jours.'];
    }
}
