<?php

namespace Database\Factories;

use App\Models\Profile;
use App\Models\Program;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Every user gets a matching profile (same first/last name) unless withoutProfile() is used.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    protected bool $withProfile = true;

    public function definition(): array
    {
        $first = fake()->firstName();
        $last = fake()->lastName();

        return [
            'name' => "$first $last",
            'email' => Str::lower(Str::ascii($first.'.'.$last)).fake()->unique()->numberBetween(1, 9999).'@example.com',
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /** Profiles are made before the afterCreating callbacks (roles, program) run. */
    protected function callAfterCreating(Collection $instances, ?Model $parent = null)
    {
        if ($this->withProfile) {
            $instances->each(function (User $user) {
                if ($user->profile()->exists()) {
                    return;
                }

                $first = Str::beforeLast($user->name, ' ');
                $last = Str::contains($user->name, ' ') ? Str::afterLast($user->name, ' ') : null;

                Profile::factory()->create(['user_id' => $user->id, 'first_name' => $first, 'last_name' => $last]);
            });
        }

        parent::callAfterCreating($instances, $parent);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function withoutProfile(): static
    {
        $factory = $this->newInstance();
        $factory->withProfile = false;

        return $factory;
    }

    /** Keep the withoutProfile() flag when further states are chained. */
    protected function newInstance(array $arguments = [])
    {
        $factory = parent::newInstance($arguments);
        $factory->withProfile = $this->withProfile;

        return $factory;
    }

    public function admin(): static
    {
        return $this->withRole('Administrator', 'Admin');
    }

    public function manager(): static
    {
        return $this->withRole('Activity Manager', 'Activity Manager');
    }

    public function participant(): static
    {
        return $this->withRole('Participant', 'Participant');
    }

    /** Puts the user in a program (an existing one, or BSIT if none is given). */
    public function inProgram(Program|int|null $program = null): static
    {
        return $this->afterCreating(function (User $user) use ($program) {
            $program ??= Program::firstOrCreate(
                ['abbreviation' => 'BSIT'],
                ['program_name' => 'Bachelor of Science in Information Technology'],
            );

            $user->setProgram($program instanceof Program ? $program->id : $program);
        });
    }

    /** The profile already exists when the role is attached (see callAfterCreating). */
    protected function withRole(string $name, string $displayName): static
    {
        return $this->afterCreating(function (User $user) use ($name, $displayName) {
            $user->addRole(Role::firstOrCreate(['name' => $name], ['display_name' => $displayName]));

            // Staff don't carry a participant number.
            if ($name !== 'Participant') {
                $user->profile()->update(['participant_number' => null]);
            }
        });
    }
}
