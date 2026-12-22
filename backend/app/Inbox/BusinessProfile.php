<?php

namespace App\Inbox;

use App\Models\AppSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Ce que l'agent client sait de l'entreprise : présentation, services,
 * livraison, paiement, rendez-vous. Saisi par l'administrateur ; l'agent
 * ne répond rien qui n'y figure pas ou qui n'est pas au catalogue.
 */
final class BusinessProfile
{
    public const KEY = 'customer_agent.profile';

    public const DEFAULTS = [
        'agent_name' => 'Codyng',
        'business_name' => 'Distributeur indépendant FOREVER LIVING PRODUCTS',
        'description' => null,
        'address' => null,
        'opening_hours' => null,
        'payment_methods' => null,
        // [['name' => 'Cocody', 'fee' => 1500], ...]
        'delivery_zones' => [],
        // [['name' => ..., 'price' => ?int, 'description' => ?string], ...]
        'services' => [],
        'faq' => null,
        'appointments_enabled' => false,
        // 1 = lundi … 7 = dimanche
        'appointment_days' => [1, 2, 3, 4, 5],
        'appointment_start' => '09:00',
        'appointment_end' => '17:00',
        'appointment_minutes' => 60,
    ];

    private function __construct(private readonly array $values) {}

    public static function load(): self
    {
        return new self(array_replace(self::DEFAULTS, (array) AppSetting::getValue(self::KEY, [])));
    }

    public static function save(array $values): void
    {
        AppSetting::updateOrCreate(
            ['user_id' => null, 'key' => self::KEY],
            ['value' => array_replace(self::DEFAULTS, array_intersect_key($values, self::DEFAULTS))],
        );
    }

    public function all(): array
    {
        return $this->values;
    }

    public function get(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    /** @return array{name: string, fee: int|float}|null zone correspondante, sans tenir compte des accents ni de la casse */
    public function deliveryZone(string $name): ?array
    {
        $slug = Str::slug($name);

        return collect($this->values['delivery_zones'])->first(fn ($zone) => Str::slug($zone['name']) === $slug);
    }

    public static function timezone(): string
    {
        return config('codyng.defaults.timezone');
    }

    /**
     * Débuts de créneaux d'une journée, passés exclus.
     *
     * @return list<Carbon>
     */
    public function appointmentSlots(Carbon $day): array
    {
        $day = $day->copy()->setTimezone(self::timezone())->startOfDay();
        if (! $this->values['appointments_enabled'] || ! in_array($day->dayOfWeekIso, array_map('intval', $this->values['appointment_days']), true)) {
            return [];
        }

        $minutes = max(5, (int) $this->values['appointment_minutes']);
        $end = $day->copy()->setTimeFromTimeString($this->values['appointment_end']);
        $slots = [];
        for ($slot = $day->copy()->setTimeFromTimeString($this->values['appointment_start']); $slot->copy()->addMinutes($minutes)->lte($end); $slot = $slot->copy()->addMinutes($minutes)) {
            if ($slot->isFuture()) {
                $slots[] = $slot->copy();
            }
        }

        return $slots;
    }
}
