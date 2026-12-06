<?php

use App\Services\SchoolYearService;
use App\Support\AdminLogin;
use App\Support\IpBlocklist;
use App\Support\Maintenance;
use App\Support\Notifications;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// The administrators' sign-in page (/admin/login/{password}): sets its key, kept hashed in .env (ADMIN_LOGIN_PASSWORD).
// Without a password, a random one is made. Prints the page's address.
Artisan::command('admin:login-password {password? : the key of the page (letters, numbers, - and _)}', function () {
    $password = (string) ($this->argument('password') ?: Str::random(32));
    if (! preg_match(AdminLogin::KEY_PATTERN, $password)) {
        $this->error('Use 8 to 128 letters, numbers, - or _ (it goes in the address).');

        return 1;
    }

    AdminLogin::setPassword($password);

    $this->info("The administrators' sign-in page: ".rtrim(config('app.url'), '/').'/admin/login/'.$password);
    $this->line('Only the hash is kept in .env: save this address somewhere safe.');
})->purpose("Set the key of the administrators' sign-in page (hashed in .env)");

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

// blocked IP addresses whose block has ended: their rows are removed (they no longer count once ended)
Schedule::call(fn () => IpBlocklist::prune())->daily()->name('blocked-ips:prune');

// "starts soon" notifications: the activity days starting within 24 hours, once per day (App\Support\Notifications)
Artisan::command('notifications:upcoming', function () {
    $this->info(Notifications::remindUpcoming().' activity day(s) reminded of.');
})->purpose('Notify about activity days starting within 24 hours');

// maintenance mode: a schedule that starts or ends is told to the open pages (Reverb) and the users
Artisan::command('maintenance:check', function () {
    $happened = Maintenance::sync();
    $this->info(match ($happened) {
        'started' => 'Maintenance started.',
        'ended' => 'Maintenance ended.',
        default => Maintenance::active() ? 'Maintenance is running.' : (Maintenance::scheduled() ? 'Maintenance is scheduled.' : 'No maintenance.'),
    });
})->purpose('Notice when scheduled maintenance starts or ends');
Schedule::command('maintenance:check')->everyMinute()->withoutOverlapping();

Schedule::command('notifications:upcoming')->everyFifteenMinutes()->withoutOverlapping();

// The notifications table as Laravel's notification system made it (notifiable_type / notifiable_id, a JSON data column):
// made again as SAAT's own (App\Models\Notification: user_id, type, title, body, href, read_at). The old
// notifications are not kept (they are only the bell's messages).
$addReportFilterRole = function ($command): void {
    if (Schema::hasTable('report_filters') && ! Schema::hasColumn('report_filters', 'role')) {
        Schema::table('report_filters', fn ($table) => $table->string('role', 40)->nullable()->after('program_id'));
        $command->info('The report filters now have a role (the administrators\' reports).');
    }
    if (Schema::hasTable('report_filters') && ! Schema::hasColumn('report_filters', 'year_level')) {
        Schema::table('report_filters', fn ($table) => $table->unsignedTinyInteger('year_level')->nullable()->after('role'));
        $command->info('The report filters now have a year level (students).');
    }
    // the students' confirmation that they are at the activity (ticked before submitting their attendance)
    if (Schema::hasTable('attendances') && ! Schema::hasColumn('attendances', 'agreed_at')) {
        Schema::table('attendances', function ($table) {
            $table->dateTime('agreed_at')->nullable()->after('face_photo_out');
            $table->dateTime('agreed_out_at')->nullable()->after('agreed_at');
        });
        $command->info('The attendances now record when the student confirmed they are at the activity.');
    }
};

$rebuildOldNotificationsTable = function ($command): void {
    if (Schema::hasTable('notifications') && Schema::hasColumn('notifications', 'notifiable_id')) {
        Schema::drop('notifications');
        (require database_path('migrations/2026_11_26_000015_create_notifications_table.php'))->up();
        $command->info('The notifications table was made again in its new form (the old notifications were removed).');
    }
};

// A database made with the old step-by-step migrations (database/migrations-legacy): runs the ones it has not had
// yet, then records the clean create_* migrations (database/migrations) as run. Its data is kept. Once per database.
Artisan::command('migrate:adopt-clean', function () use ($rebuildOldNotificationsTable, $addReportFilterRole) {
    if (! Schema::hasTable('migrations')) {
        $this->info('This database has no migrations yet: run php artisan migrate.');

        return 0;
    }

    // the clean create_* migrations that stand for the old ones (newer migrations are run normally afterwards)
    $clean = collect(File::files(database_path('migrations')))
        ->map(fn ($file) => $file->getFilenameWithoutExtension())
        ->filter(fn (string $name) => str_starts_with($name, '0001_01_01_') || str_starts_with($name, '2026_11_26_'))
        ->sort()
        ->values();
    $recorded = DB::table('migrations')->pluck('migration');
    if ($recorded->diff(collect(File::files(database_path('migrations')))->map(fn ($file) => $file->getFilenameWithoutExtension()))->isEmpty()) {
        $rebuildOldNotificationsTable($this);
        // and the migrations newer than the clean ones (e.g. report_filters)
        $this->call('migrate', ['--force' => true]);
        $addReportFilterRole($this);
        $this->info('This database already uses the clean migrations.');

        return 0;
    }

    $this->info('Bringing the database up to date with the old migrations...');
    $this->call('migrate', ['--path' => 'database/migrations-legacy', '--force' => true]);

    DB::transaction(function () use ($clean) {
        DB::table('migrations')->delete();
        DB::table('migrations')->insert($clean->map(fn ($name) => ['migration' => $name, 'batch' => 1])->all());
    });

    $rebuildOldNotificationsTable($this);

    // then the migrations newer than the clean ones (e.g. report_filters)
    $this->call('migrate', ['--force' => true]);
    $addReportFilterRole($this);

    $this->info('Done: the clean migrations are recorded as run. Your data is unchanged.');

    return 0;
})->purpose('Switch a database made with the old migrations to the clean create_* migrations (keeps its data)');

// Blocked IP addresses (System > Security Monitor): unblock one, or all of them (--all), e.g. if you locked yourself out.
Artisan::command('security:unblock {ip? : the IP address} {--all : every blocked address}', function () {
    if ($this->option('all')) {
        $this->info(IpBlocklist::clear().' blocked IP address(es) unblocked.');

        return 0;
    }

    $ip = (string) $this->argument('ip');
    if ($ip === '') {
        $blocked = IpBlocklist::all();
        $blocked->isEmpty()
            ? $this->info('No IP address is blocked.')
            : $this->table(['IP address', 'Blocked by', 'Until'], $blocked->map(fn (array $block) => [$block['ip'], $block['blocked_by'] ?? '', $block['expires_at'] ?? 'unblocked'])->all());

        return 0;
    }

    if (! IpBlocklist::unblock($ip)) {
        $this->error("{$ip} is not blocked.");

        return 1;
    }
    $this->info("{$ip} is unblocked.");

    return 0;
})->purpose('Unblock a blocked IP address (or --all); without one, list them');
