<?php

namespace Database\Factories;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Profile>
 */
class ProfileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->withoutProfile(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            // e.g. 2024-00123
            'participant_number' => fake()->unique()->numerify(fake()->numberBetween(2021, 2025).'-#####'),
            // Philippine mobile format, e.g. 09171234567
            'contact_number' => fake()->numerify('09#########'),
        ];
    }

    /** Staff accounts (admins, activity managers) have no participant number. */
    public function staff(): static
    {
        return $this->state(fn () => ['participant_number' => null]);
    }
}
