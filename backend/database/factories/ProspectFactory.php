<?php

namespace Database\Factories;

use App\Enums\InterestLevel;
use App\Enums\ProspectStage;
use App\Models\Prospect;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Prospect>
 */
class ProspectFactory extends Factory
{
    public function definition(): array
    {
        $phone = '+22507'.fake()->unique()->numerify('########');
        $stage = fake()->randomElement(ProspectStage::cases());

        return [
            'user_id' => User::factory(),
            'first_name' => fake('fr_FR')->firstName(),
            'last_name' => fake('fr_FR')->lastName(),
            'phone' => $phone,
            'phone_normalized' => $phone,
            'email' => fake()->boolean(60) ? fake()->unique()->safeEmail() : null,
            'city' => fake()->randomElement(['Abidjan', 'Bouaké', 'Yamoussoukro', 'San-Pédro', 'Daloa', 'Korhogo']),
            'country' => 'CI',
            'profession' => fake()->randomElement(['Commerçante', 'Enseignant', 'Infirmière', 'Étudiant', 'Coiffeuse', 'Comptable', null]),
            'interests' => fake()->randomElements(['bien-être', 'beauté', 'nutrition', 'sport', 'soins de la peau'], 2),
            'needs' => null,
            'stage' => $stage,
            'interest_level' => $stage === ProspectStage::New ? null : fake()->randomElement(InterestLevel::cases()),
            'next_follow_up_at' => fake()->boolean(40) ? now()->addDays(fake()->numberBetween(-3, 10)) : null,
        ];
    }

    public function doNotContact(): static
    {
        return $this->state(fn () => ['do_not_contact' => true, 'consent_status' => 'refused', 'opted_out_at' => now()]);
    }
}
