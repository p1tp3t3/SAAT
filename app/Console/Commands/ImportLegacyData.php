<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Program;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultLocation;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Imports accounts, roles, the IT program and activities
 * from a CampusTrack2 (Laratrust schema) phpMyAdmin dump into this schema.
 *
 * Usage: php artisan campustrack:import-legacy "C:\path\to\campustrack.sql"
 *
 * Safe to run more than once: users are matched by email, roles by name,
 * the program by abbreviation and activities by id.
 * Attendance records are not imported.
 */
class ImportLegacyData extends Command
{
    protected $signature = 'campustrack:import-legacy
        {path : Path to the CampusTrack2 .sql dump}
        {--program=BSIT : Abbreviation of the only program to import}';

    protected $description = 'Import accounts, roles, the IT program and activities from a CampusTrack2 SQL dump';

    private const TEMP_DATABASE = 'campustrack_legacy_import';

    /** Corrupted characters found in the dump, mapped to their intended text. */
    private const TEXT_FIXES = [
        "Ni\u{010F}\u{017C}\u{02DD}o" => 'Niño',
    ];

    /** Words that belong to the surname when splitting a full name. */
    private const SURNAME_PARTICLES = ['de', 'dela', 'del', 'delos', 'de los', 'san', 'sta', 'sto', 'van', 'von'];

    public function handle(): int
    {
        $path = $this->argument('path');

        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        $this->loadDumpIntoTemporaryDatabase($path);

        try {
            $legacy = DB::connection('legacy');

            DB::transaction(function () use ($legacy) {
                $roleIds = $this->importRoles($legacy);
                $program = $this->importProgram($legacy);
                $userIds = $this->importUsers($legacy, $roleIds, $program);
                $this->importActivities($legacy, $userIds, $program);
            });
        } finally {
            DB::connection('legacy')->statement('DROP DATABASE IF EXISTS `'.self::TEMP_DATABASE.'`');
            DB::purge('legacy');
        }

        $this->info('Import finished.');

        return self::SUCCESS;
    }

    private function loadDumpIntoTemporaryDatabase(string $path): void
    {
        $base = Config::get('database.connections.'.Config::get('database.default'));

        DB::statement('DROP DATABASE IF EXISTS `'.self::TEMP_DATABASE.'`');
        DB::statement('CREATE DATABASE `'.self::TEMP_DATABASE.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        Config::set('database.connections.legacy', array_merge($base, ['database' => self::TEMP_DATABASE]));
        DB::purge('legacy');

        $this->line('Loading dump into a temporary database...');
        DB::connection('legacy')->unprepared(file_get_contents($path));
    }

    /**
     * @return array<int, int> legacy role id => role id
     */
    private function importRoles($legacy): array
    {
        $map = [];

        foreach ($legacy->table('roles')->get() as $row) {
            // CampusTrack2's "Activity Organizer" is called "Activity Organizer" here.
            $role = Role::updateOrCreate(
                ['name' => $row->name === 'Activity Organizer' ? 'Activity Organizer' : $row->name],
                ['display_name' => $row->display_name, 'description' => $row->description],
            );
            $map[$row->id] = $role->id;
        }

        $this->line('Roles: '.count($map));

        return $map;
    }

    private function importProgram($legacy): ?Program
    {
        $row = $legacy->table('programs')->where('abbreviation', $this->option('program'))->first();

        if (! $row) {
            $this->warn('Program '.$this->option('program').' not found in the dump; users and activities will have no program.');

            return null;
        }

        $program = Program::updateOrCreate(
            ['abbreviation' => $row->abbreviation],
            ['program_name' => $row->program_name],
        );
        $program->legacy_id = $row->id;

        $this->line("Program: {$program->abbreviation}");

        return $program;
    }

    /**
     * @return array<int, int> legacy user id => user id
     */
    private function importUsers($legacy, array $roleIds, ?Program $program): array
    {
        $map = [];
        $rolesByUser = $legacy->table('role_user')->get()->groupBy('user_id');

        foreach ($legacy->table('users')->orderBy('id')->get() as $row) {
            $name = $this->fixText($row->name);

            $attributes = [
                'password' => $row->password, // already a bcrypt hash; written without re-hashing
                'email_verified_at' => $row->email_verified_at,
                'remember_token' => $row->remember_token,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ];

            $existingId = DB::table('users')->where('email', $row->email)->value('id');

            if ($existingId) {
                DB::table('users')->where('id', $existingId)->update($attributes);
                $userId = $existingId;
            } else {
                $userId = DB::table('users')->insertGetId(['email' => $row->email] + $attributes);
            }

            $map[$row->id] = $userId;
            $user = User::find($userId);

            [$firstName, $lastName] = $this->splitName($name);
            $user->profile()->updateOrCreate(['user_id' => $userId], ['first_name' => $firstName, 'last_name' => $lastName]);

            $user->roles()->sync(
                $rolesByUser->get($row->id, collect())
                    ->pluck('role_id')
                    ->map(fn ($legacyRoleId) => $roleIds[$legacyRoleId] ?? null)
                    ->filter()
                    ->values()
                    ->all()
            );

            $belongsToProgram = $program && (int) $row->program_id === (int) $program->legacy_id;
            $user->setProgram($belongsToProgram ? $program->id : null);
        }

        $this->line('Accounts: '.count($map));

        return $map;
    }

    private function importActivities($legacy, array $userIds, ?Program $program): void
    {
        $programsByActivity = $legacy->table('activity_program')->get()->groupBy('activity_id');
        $count = 0;

        foreach ($legacy->table('activities')->orderBy('id')->get() as $row) {
            if (! isset($userIds[$row->organizer_id])) {
                $this->warn("Skipped activity {$row->id}: activity organizer {$row->organizer_id} was not imported.");

                continue;
            }

            $programIds = $programsByActivity->get($row->id, collect())
                ->pluck('program_id')
                ->filter(fn ($legacyProgramId) => $program && (int) $legacyProgramId === (int) $program->legacy_id)
                ->map(fn () => $program->id)
                ->values()
                ->all();

            $scope = $row->program_scope ?? 'all';

            $attributes = [
                'description' => $row->description,
                'program_scope' => $scope,
                // The old system called program-enrolled participants "students".
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ];

            // each is an activity with one schedule (one imported before keeps its activity)
            $attributes['activity_id'] = DB::table('activity_schedules')->where('id', $row->id)->value('activity_id') ?? DB::table('activities')->insertGetId([
                'activity_number' => Activity::nextActivityNumber(Carbon::parse($row->created_at ?? now())),
                'title' => $row->title,
                'organizer_id' => $userIds[$row->organizer_id],
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);
            DB::table('activity_schedules')->updateOrInsert(['id' => $row->id], $attributes);

            // the programs it is limited to (activity_schedule_program)
            DB::table('activity_schedule_program')->where('activity_schedule_id', $row->id)->delete();
            if ($scope === 'specific') {
                DB::table('activity_schedule_program')->insert(array_map(
                    fn ($programId) => ['activity_schedule_id' => $row->id, 'program_id' => $programId, 'created_at' => $row->created_at, 'updated_at' => $row->updated_at],
                    array_values(array_unique($programIds)),
                ));
            }

            // its dates and place are kept on its (one) day; check-in always verifies the location (the campus without a pin)
            if ($row->start_date) {
                DB::table('activity_days')->updateOrInsert(
                    ['activity_schedule_id' => $row->id, 'date' => substr((string) $row->start_date, 0, 10)],
                    [
                        'starts_at' => $row->start_date,
                        'ends_at' => $row->end_date ?? $row->start_date,
                        // QR codes are drawn from a plain code (each day has its own); old check-in URLs get a new one
                        'status' => $row->status ?? 'pending',
                        'qr_code' => blank($row->qr_code) || str_starts_with((string) $row->qr_code, 'http') ? Str::random(32) : $row->qr_code,
                        'location' => $row->location,
                        'latitude' => $row->latitude ?? DefaultLocation::latitude(),
                        'longitude' => $row->longitude ?? DefaultLocation::longitude(),
                        'geofence_radius' => $row->geofence_radius ?? config('geofence.default_radius_meters', 100),
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                    ],
                );
            }
            $count++;
        }

        $this->line("Activities: {$count}");
    }

    private function fixText(?string $value): ?string
    {
        return $value === null ? null : strtr($value, self::TEXT_FIXES);
    }

    /**
     * "Manilyn Dela Serna" => ["Manilyn", "Dela Serna"]; "Adrian Kyle Jumig" => ["Adrian Kyle", "Jumig"].
     *
     * @return array{0: string, 1: ?string}
     */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY);

        if (count($parts) < 2) {
            return [$name, null];
        }

        $lastStart = count($parts) - 1;
        while ($lastStart > 1 && in_array(strtolower($parts[$lastStart - 1]), self::SURNAME_PARTICLES, true)) {
            $lastStart--;
        }

        return [implode(' ', array_slice($parts, 0, $lastStart)), implode(' ', array_slice($parts, $lastStart))];
    }
}
