<?php

use App\Services\SchoolYearService;
use App\Support\Notifications;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Creates the next school year (with its two semesters) once the current one has ended.
// It also happens on its own whenever the current semester is looked up; this keeps it on time.
Artisan::command('school-years:roll', function (SchoolYearService $schoolYears) {
    $created = $schoolYears->ensureCurrent();
    $this->info($created ? "Created {$created} school year(s)." : 'The current school year is already set up.');
})->purpose('Create the next school year once the current one has ended');

Schedule::command('school-years:roll')->daily();

// "starts soon" notifications: the activity days starting within 24 hours, once per day (App\Support\Notifications)
Artisan::command('notifications:upcoming', function () {
    $this->info(Notifications::remindUpcoming().' activity day(s) reminded of.');
})->purpose('Notify about activity days starting within 24 hours');

Schedule::command('notifications:upcoming')->everyFifteenMinutes()->withoutOverlapping();

// A database made with the old step-by-step migrations (database/migrations-legacy): runs the ones it has not had
// yet, then records the clean create_* migrations (database/migrations) as run. Its data is kept. Once per database.
Artisan::command('migrate:adopt-clean', function () {
    if (! Schema::hasTable('migrations')) {
        $this->info('This database has no migrations yet: run php artisan migrate.');

        return 0;
    }

    $clean = collect(File::files(database_path('migrations')))->map(fn ($file) => $file->getFilenameWithoutExtension())->sort()->values();
    $recorded = DB::table('migrations')->pluck('migration');
    if ($recorded->diff($clean)->isEmpty()) {
        $this->info('This database already uses the clean migrations.');

        return 0;
    }

    $this->info('Bringing the database up to date with the old migrations...');
    $this->call('migrate', ['--path' => 'database/migrations-legacy', '--force' => true]);

    DB::transaction(function () use ($clean) {
        DB::table('migrations')->delete();
        DB::table('migrations')->insert($clean->map(fn ($name) => ['migration' => $name, 'batch' => 1])->all());
    });

    $this->info('Done: the clean migrations are recorded as run. Your data is unchanged.');

    return 0;
})->purpose('Switch a database made with the old migrations to the clean create_* migrations (keeps its data)');
