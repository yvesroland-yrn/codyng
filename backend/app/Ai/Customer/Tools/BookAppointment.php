<?php

namespace App\Ai\Customer\Tools;

use App\Enums\ReminderType;
use App\Inbox\BusinessProfile;
use App\Inbox\InboxService;
use App\Inbox\ProspectLinker;
use App\Models\InboxConversation;
use App\Services\ReminderService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class BookAppointment extends CustomerTool
{
    use FindsAppointmentSlots, ValidatesContact;

    public function __construct(
        private readonly ProspectLinker $linker,
        private readonly ReminderService $reminders,
    ) {}

    public function name(): string
    {
        return 'book_appointment';
    }

    public function description(): string
    {
        return 'Réserve le créneau choisi par le client, parmi ceux de list_appointment_slots.';
    }

    public function properties(): array
    {
        return [
            'starts_at' => ['type' => 'string', 'description' => 'Début du créneau, AAAA-MM-JJ HH:MM'],
            'reason' => ['type' => 'string', 'description' => 'Objet du rendez-vous'],
            ...$this->contactProperties(),
        ];
    }

    public function required(): array
    {
        return ['starts_at', 'reason', 'customer_name'];
    }

    public function rules(): array
    {
        return [
            'starts_at' => ['required', 'date_format:Y-m-d H:i'],
            'reason' => ['required', 'string', 'max:300'],
            ...$this->contactRules(),
        ];
    }

    public function writes(): bool
    {
        return true;
    }

    public function execute(InboxConversation $conversation, array $input): array
    {
        $phone = $this->phone($conversation, $input);
        $start = Carbon::createFromFormat('Y-m-d H:i', $input['starts_at'], BusinessProfile::timezone())->startOfMinute();

        // Deux clients ne peuvent pas prendre le même créneau au même instant.
        Cache::lock("inbox:appointments:{$conversation->user_id}", 20)->block(10, function () use ($conversation, $input, $phone, $start) {
            $free = collect($this->freeSlots($conversation, $start))->contains(fn (Carbon $slot) => $slot->equalTo($start));
            if (! $free) {
                $this->fail('Ce créneau n\'est pas libre : propose ceux de list_appointment_slots.');
            }
            DB::transaction(function () use ($conversation, $input, $phone, $start) {
                $prospect = $this->linker->link($conversation, $input['customer_name'], $phone);
                $this->reminders->schedule($prospect, $conversation->user, [
                    'due_at' => $start->copy()->utc(),
                    'type' => ReminderType::Meeting->value,
                    'note' => $input['reason'],
                ], 'ai');
            });
        });

        $when = $start->locale('fr')->isoFormat('dddd D MMMM [à] HH:mm');
        app(InboxService::class)->notifyOwner($conversation, 'new_appointment', 'Nouveau rendez-vous', "{$input['customer_name']}, {$when} : {$input['reason']}");

        return ['statut' => 'Rendez-vous enregistré.', 'date' => $when];
    }
}
