<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * The roles. Access is decided by role (see the gates in AppServiceProvider); there are no separate permissions.
 */
class RoleSeeder extends Seeder
{
    public const ROLES = [
        'Administrator' => 'System administrator with full access',
        'Activity Organizer' => 'User who creates and organizes activities',
        'Program Head' => 'Monitors the attendance and analytics of their programs',
        'Participant' => 'Student who attends activities',
    ];

    /** What a role is called on screen, when not its name (the Participant role is shown as Student). */
    public const DISPLAY_NAMES = ['Participant' => 'Student'];

    public function run(): void
    {
        foreach (self::ROLES as $name => $description) {
            Role::updateOrCreate(['name' => $name], ['display_name' => self::DISPLAY_NAMES[$name] ?? $name, 'description' => $description]);
        }
    }
}
