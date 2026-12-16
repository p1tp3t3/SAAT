<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class DatabaseSeeder extends Seeder
{
    /** Disks holding uploaded files (activities/: posters, venue photos and attendance photos; profiles/: profile pictures). */
    private const UPLOAD_DISKS = ['local', 'public'];

    /**
     * Roles and programs first: the demo accounts use them. Then the test data (100 students, 26 activities with 31 schedules and
     * their attendance, their kiosks and attendance requests, 100 activity log entries, saved report filters), except in tests, which expect an empty
     * system.
     */
    public function run(): void
    {
        $this->refreshStorage();

        $this->call([
            RoleSeeder::class,
            ProgramSeeder::class,
            // the first school year and its semesters (later ones are added on their own)
            SchoolYearSeeder::class,
            UserSeeder::class,
        ]);

        if (! app()->environment('testing')) {
            // StudentAttendanceSeeder runs StudentSeeder and ActivitySeeder first
            $this->call(StudentAttendanceSeeder::class);
            // the kiosks they were taken at, and the attendance requests sent there by ID number
            $this->call(KioskSeeder::class);
            // 100 entries of the activity log, and saved report filters for the demo staff accounts
            $this->call([ActivityLogSeeder::class, ReportFilterSeeder::class]);
        }
    }

    /**
     * Deletes the uploaded files left over from a previous database, so a fresh database
     * (php artisan migrate:fresh --seed) starts with empty storage.
     *
     * Only when the database is fresh (no users yet): seeding an existing database keeps its files,
     * because its activities and attendance records still point to them. Never in tests, which seed
     * before every test and must not touch the real storage.
     */
    public function refreshStorage(): void
    {
        // Uploads live on disk, shared by every database: seeding a test database (e.g. campus_track_test)
        // must never delete the real uploads of the app's own database.
        $database = (string) config('database.connections.'.config('database.default').'.database');
        if (app()->environment('testing') || preg_match('/_test(ing)?$/', $database) || User::query()->exists()) {
            return;
        }

        $deleted = 0;
        foreach (self::UPLOAD_DISKS as $disk) {
            // folders only: files such as .gitignore at the top of the disk stay
            foreach (Storage::disk($disk)->directories() as $directory) {
                Storage::disk($disk)->deleteDirectory($directory);
                $deleted++;
            }
        }

        // the folder of the profile pictures stays, empty (the new accounts have none yet)
        Storage::disk('local')->makeDirectory(User::AVATAR_DIRECTORY);

        $this->command?->info($deleted ? "Cleared {$deleted} upload folder(s) from storage." : 'Storage has no uploaded files to clear.');
    }
}
