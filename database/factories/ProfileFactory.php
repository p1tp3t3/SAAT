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
            // Philippine mobile format, e.g. 09171234567
            'contact_number' => fake()->numerify('09#########'),
        ];
    }
}
