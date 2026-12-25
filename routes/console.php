<?php

use App\Models\Enrollment;
use App\Models\Kiosk;
use App\Models\User;
use App\Services\SchoolYearService;
use App\Support\ActivityFiles;
use App\Support\ActivityTables;
use App\Support\AdminLogin;
use App\Support\Maintenance;
use App\Support\NormalizedTables;
use App\Support\Notifications;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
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

// students whose rolling average fell below the threshold: their program heads are told, once each time
Artisan::command('notifications:attendance-alerts', function () {
    $this->info(Notifications::attendanceAlerts().' student(s) alerted of.');
})->purpose('Tell program heads about students who fell below the attendance threshold');
Schedule::command('notifications:attendance-alerts')->dailyAt('07:00')->withoutOverlapping();

// old notifications: read ones after 60 days, every one after 180 (Notifications::prune)
Artisan::command('notifications:prune', function () {
    $this->info(Notifications::prune().' old notification(s) deleted.');
})->purpose('Delete old notifications');
Schedule::command('notifications:prune')->daily();

// The notifications table as Laravel's notification system made it (notifiable_type / notifiable_id, a JSON data column):
// made again as SAAT's own (App\Models\Notification: user_id, type, title, body, href, read_at). The old
// notifications are not kept (they are only the bell's messages).
$addReportFilterRole = function ($command): void {
    // a student who shifts gets another enrollment in the same semester (not one per semester any more)
    if (Schema::hasTable('enrollments') && Schema::hasIndex('enrollments', 'enrollments_user_id_semester_id_unique')) {
        if (! Schema::hasIndex('enrollments', 'enrollments_user_id_semester_id_index')) {
            Schema::table('enrollments', fn ($table) => $table->index(['user_id', 'semester_id']));
        }
        Schema::table('enrollments', fn ($table) => $table->dropUnique('enrollments_user_id_semester_id_unique'));
        $command->info('A student who shifts can now have another enrollment in the same semester.');
    }
    // a student's program now is the one of their newest enrollment: user_program is gone (a program it had that their newest
    // enrollment does not is first saved as their enrollment in the current semester)
    if (Schema::hasTable('user_program') && Schema::hasTable('enrollments')) {
        $moved = 0;
        foreach (DB::table('user_program')->get() as $link) {
            $newest = Enrollment::where('user_id', $link->user_id)->where('enrollments.id', Enrollment::newestId())->value('program_id');
            if ((int) $newest !== (int) $link->program_id && ($student = User::find($link->user_id))) {
                $student->setProgram((int) $link->program_id);
                $moved++;
            }
        }
        Schema::drop('user_program');
        $command->info("The user_program table was removed: the students' programs come from their enrollments ({$moved} enrolled in the current semester).");
    }
    // the staff pages left /admin (admin.activities.* -> activities.*, admin.reports.* -> organizer.reports.*, ...):
    // the activity log keeps each action's route name
    if (Schema::hasTable('activity_logs') && DB::table('activity_logs')->where('action', 'like', 'admin.%')->exists()) {
        $renamed = 0;
        foreach (['admin.activities.' => 'activities.', 'admin.kiosks.' => 'kiosks.', 'admin.attendance-requests.' => 'attendance-requests.', 'admin.programs.' => 'programs.', 'admin.students.' => 'organizer.students.', 'admin.reports.' => 'organizer.reports.'] as $from => $to) {
            $renamed += DB::table('activity_logs')->where('action', 'like', $from.'%')->update(['action' => DB::raw('CONCAT('.DB::getPdo()->quote($to).', SUBSTRING(action, '.(strlen($from) + 1).'))')]);
        }
        $renamed += DB::table('activity_logs')->where('action', 'admin.analytics')->update(['action' => 'organizer.analytics']);
        if ($renamed) {
            $command->info("{$renamed} activity log entries now use the new page names.");
        }
    }
    // the Participant role is now called Student (its name, not only how it is shown); a Student role already made
    // (e.g. by RoleSeeder) takes its accounts, and the saved report filters of that role follow it
    if (Schema::hasTable('roles') && ($old = DB::table('roles')->where('name', 'Participant')->first())) {
        DB::transaction(function () use ($old) {
            $new = DB::table('roles')->where('name', 'Student')->first();
            if ($new) {
                $has = DB::table('user_roles')->where('role_id', $new->id)->pluck('user_id');
                DB::table('user_roles')->where('role_id', $old->id)->whereNotIn('user_id', $has)->update(['role_id' => $new->id]);
                DB::table('user_roles')->where('role_id', $old->id)->delete();
                DB::table('roles')->where('id', $old->id)->delete();
                DB::table('roles')->where('id', $new->id)->update(['description' => 'Student who attends activities']);
            } else {
                DB::table('roles')->where('id', $old->id)->update(['name' => 'Student', 'description' => 'Student who attends activities']);
            }
            if (Schema::hasColumn('report_filters', 'role')) {
                DB::table('report_filters')->where('role', 'Participant')->update(['role' => 'Student']);
            }
        });
        $command->info('The Participant role is now called Student.');
    }
    if (Schema::hasTable('report_filters') && ! Schema::hasColumn('report_filters', 'role')) {
        Schema::table('report_filters', fn ($table) => $table->string('role', 40)->nullable()->after('program_id'));
        $command->info('The report filters now have a role (the administrators\' reports).');
    }
    if (Schema::hasTable('report_filters') && ! Schema::hasColumn('report_filters', 'year_level')) {
        Schema::table('report_filters', fn ($table) => $table->unsignedTinyInteger('year_level')->nullable()->after('role'));
        $command->info('The report filters now have a year level (students).');
    }
    // the Security & Logs report was replaced by the Activity Logs one: its saved filters make that (the sample ones are renamed)
    if (Schema::hasTable('report_filters') && DB::table('report_filters')->where('type', 'security')->exists()) {
        foreach (['Security - last 30 days' => 'Activity logs - last 30 days', "Students' sign-ins - this semester" => "Students' activity logs - this semester"] as $old => $new) {
            DB::table('report_filters')->where('type', 'security')->where('name', $old)->update(['name' => $new]);
        }
        $changed = DB::table('report_filters')->where('type', 'security')->update(['type' => 'logs']);
        $command->info("{$changed} saved Security & Logs report filter(s) now make the Activity Logs report.");
    }
    // the students' confirmation that they are at the activity (ticked before submitting their attendance)
    if (Schema::hasTable('attendances') && Schema::hasColumn('attendances', 'check_in_time') && ! Schema::hasColumn('attendances', 'agreed_at')) {
        Schema::table('attendances', function ($table) {
            $table->dateTime('agreed_at')->nullable()->after('face_photo_out');
            $table->dateTime('agreed_out_at')->nullable()->after('agreed_at');
        });
        $command->info('The attendances now record when the student confirmed they are at the activity.');
    }
    // the kiosks' QR codes change after each use
    if (Schema::hasTable('kiosks') && ! Schema::hasColumn('kiosks', 'qr_version')) {
        Schema::table('kiosks', function ($table) {
            $table->unsignedInteger('qr_version')->default(0)->after('number');
            $table->boolean('qr_used')->default(false)->after('qr_version');
        });
        $command->info('The QR code of a kiosk now changes after each student who submits with it.');
    }
    // (the switch that closed a kiosk was removed: a kiosk is open until its activity is over)
    if (Schema::hasTable('kiosks') && Schema::hasColumn('kiosks', 'is_open')) {
        Schema::table('kiosks', fn ($table) => $table->dropColumn('is_open'));
        $command->info('The kiosks are open until their activity is over.');
    }
    // the kiosk number is called the kiosk code
    if (Schema::hasTable('kiosks') && Schema::hasColumn('kiosks', 'kiosk_number')) {
        Schema::table('kiosks', fn ($table) => $table->renameColumn('kiosk_number', 'kiosk_code'));
        if (Schema::hasIndex('kiosks', 'kiosks_kiosk_number_unique')) {
            // (made again under its new name: an older MariaDB cannot rename an index)
            Schema::table('kiosks', fn ($table) => $table->dropUnique('kiosks_kiosk_number_unique'));
            Schema::table('kiosks', fn ($table) => $table->unique('kiosk_code'));
        }
        $command->info('The kiosk numbers are now called kiosk codes.');
    }
    // each kiosk has a kiosk code
    if (Schema::hasTable('kiosks') && ! Schema::hasColumn('kiosks', 'kiosk_code')) {
        Schema::table('kiosks', fn ($table) => $table->string('kiosk_code', 24)->nullable()->after('activity_schedule_id'));
    }
    // (also those of the first form, KSK-2026-1216-01, which counted up)
    if (Schema::hasTable('kiosks') && ($kiosks = DB::table('kiosks')->whereNull('kiosk_code')->orWhere('kiosk_code', 'like', 'KSK-%')->pluck('id'))->isNotEmpty()) {
        $kiosks->each(fn ($id) => DB::table('kiosks')->where('id', $id)->update(['kiosk_code' => Kiosk::newKioskCode()]));
        $command->info('Each kiosk now has a kiosk code (K-7QX4MB).');
    }
    if (Schema::hasTable('kiosks') && ! Schema::hasIndex('kiosks', ['kiosk_code'], 'unique')) {
        Schema::table('kiosks', fn ($table) => $table->string('kiosk_code', 24)->nullable(false)->unique()->change());
    }
    // (it names the kiosk: the count within the activity, "Kiosk 1", is gone)
    if (Schema::hasTable('kiosks') && Schema::hasColumn('kiosks', 'number')) {
        // the foreign key needs an index of its own before the one with the count goes
        Schema::table('kiosks', fn ($table) => $table->index('activity_schedule_id'));
        Schema::table('kiosks', fn ($table) => $table->dropUnique(['activity_schedule_id', 'number']));
        Schema::table('kiosks', fn ($table) => $table->dropColumn('number'));
        $command->info('The kiosks are now named by their kiosk code.');
    }
    // the kiosks are the organizers', used at all of their activities, instead of each activity's: the first kiosk of every activity of an
    // organizer becomes one kiosk, the second another one... (the newest is kept, with its kiosk code; the records of the others move to it)
    if (Schema::hasTable('kiosks') && ! Schema::hasColumn('kiosks', 'organizer_id')) {
        Schema::table('kiosks', fn ($table) => $table->unsignedBigInteger('organizer_id')->nullable()->after('id'));
        DB::table('kiosks')
            ->join('activity_schedules', 'activity_schedules.id', '=', 'kiosks.activity_schedule_id')
            ->join('activities', 'activities.id', '=', 'activity_schedules.activity_id')
            ->orderBy('kiosks.id')
            ->get(['kiosks.id', 'kiosks.activity_schedule_id', 'activities.organizer_id'])
            ->groupBy('activity_schedule_id')
            ->flatMap(fn ($kiosks) => $kiosks->values()->map(fn ($kiosk, int $index) => ['id' => $kiosk->id, 'organizer_id' => $kiosk->organizer_id, 'index' => $index]))
            ->groupBy(fn (array $kiosk) => $kiosk['organizer_id'].'-'.$kiosk['index'])
            ->each(function ($same) {
                $kept = $same->max('id');
                $others = $same->pluck('id')->reject(fn ($id) => $id === $kept)->values();
                foreach (['attendances' => ['kiosk_id', 'kiosk_out_id'], 'attendance_requests' => ['kiosk_id']] as $name => $columns) {
                    foreach ($columns as $column) {
                        if (Schema::hasTable($name) && Schema::hasColumn($name, $column)) {
                            DB::table($name)->whereIn($column, $others)->update([$column => $kept]);
                        }
                    }
                }
                DB::table('kiosks')->whereIn('id', $others)->delete();
                // (its link is a new one, so it is started again)
                DB::table('kiosks')->where('id', $kept)->update(['organizer_id' => $same->first()['organizer_id'], 'device_hash' => null, 'last_seen_at' => null]);
            });
        foreach (Schema::getForeignKeys('kiosks') as $key) {
            if ($key['columns'] === ['activity_schedule_id']) {
                Schema::table('kiosks', fn ($table) => $table->dropForeign($key['name']));
            }
        }
        Schema::table('kiosks', fn ($table) => $table->dropColumn('activity_schedule_id'));
        Schema::table('kiosks', fn ($table) => $table->unsignedBigInteger('organizer_id')->nullable(false)->change());
        Schema::table('kiosks', fn ($table) => $table->foreign('organizer_id')->references('id')->on('users')->cascadeOnDelete());
        $command->info('The kiosks now belong to the organizers ('.DB::table('kiosks')->count().' kiosks), for all of their activities. Their links are new: copy them from Kiosk Management.');
    }
    // the color of each kiosk's pin
    if (Schema::hasTable('kiosks') && ! Schema::hasColumn('kiosks', 'color')) {
        Schema::table('kiosks', fn ($table) => $table->string('color', 7)->nullable()->after('kiosk_code'));
    }
    if (Schema::hasTable('kiosks') && ($kiosks = DB::table('kiosks')->whereNull('color')->orderBy('id')->get(['id', 'organizer_id']))->isNotEmpty()) {
        $kiosks->each(fn ($kiosk) => DB::table('kiosks')->where('id', $kiosk->id)->update(['color' => Kiosk::newColor($kiosk->organizer_id)]));
        Schema::table('kiosks', fn ($table) => $table->string('color', 7)->nullable(false)->change());
        $command->info('Each kiosk now has a color, for its pin on the maps.');
    }
    // where the kiosks are, for the maps
    if (Schema::hasTable('kiosks') && ! Schema::hasColumn('kiosks', 'latitude')) {
        Schema::table('kiosks', function ($table) {
            $table->decimal('latitude', 10, 7)->nullable()->after('last_seen_at');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->decimal('accuracy', 10, 2)->nullable()->after('longitude');
            $table->dateTime('located_at')->nullable()->after('accuracy');
        });
        $command->info('The kiosks now keep their location, for the maps.');
    }
    // the kiosk each Time In / Time Out was taken at
    if (Schema::hasTable('attendances') && ! Schema::hasColumn('attendances', 'kiosk_id')) {
        Schema::table('attendances', function ($table) {
            $table->unsignedBigInteger('kiosk_id')->nullable()->index()->after('agreed_out_at');
        });
        $command->info('The attendances now record the kiosk they were taken at.');
    }
    // the Time Out is at the kiosk of the Time In: one kiosk for each attendance, not the same one twice
    if (Schema::hasTable('attendances') && Schema::hasColumn('attendances', 'kiosk_out_id')) {
        DB::table('attendances')->whereNull('kiosk_id')->whereNotNull('kiosk_out_id')->update(['kiosk_id' => DB::raw('kiosk_out_id')]);
        foreach (Schema::getForeignKeys('attendances') as $key) {
            if ($key['columns'] === ['kiosk_out_id']) {
                Schema::table('attendances', fn ($table) => $table->dropForeign($key['name']));
            }
        }
        Schema::table('attendances', fn ($table) => $table->dropColumn('kiosk_out_id'));
        $command->info('An attendance now has one kiosk, for its Time In and its Time Out.');
    }
    // that is a kiosk of the kiosks table (a foreign key; one that is gone: none)
    foreach (Schema::hasTable('kiosks') && Schema::hasTable('attendances') ? ['kiosk_id'] : [] as $column) {
        if (! collect(Schema::getForeignKeys('attendances'))->contains(fn (array $key) => $key['columns'] === [$column])) {
            DB::table('attendances')->whereNotNull($column)->whereNotIn($column, DB::table('kiosks')->select('id'))->update([$column => null]);
            Schema::table('attendances', fn ($table) => $table->foreign($column)->references('id')->on('kiosks')->nullOnDelete());
            $command->info("The {$column} of the attendances is now linked to the kiosks.");
        }
    }
    // the first sign-in's account setup (profile checked, own password chosen); the accounts already in use have done it
    if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'already_updated_profile')) {
        Schema::table('users', function ($table) {
            $table->boolean('already_updated_profile')->default(false)->after('color');
            $table->boolean('already_updated_password')->default(false)->after('already_updated_profile');
        });
        DB::table('users')->update(['already_updated_profile' => true, 'already_updated_password' => true]);
        $command->info('The accounts now set up their profile and password on their first sign-in (the existing accounts count as set up).');
    }
    // (check-in always verifies the location)
    if (Schema::hasTable('attendances') && Schema::hasColumn('attendances', 'verification_method')) {
        Schema::table('attendances', fn ($table) => $table->dropColumn('verification_method'));
        $command->info('The verification method of the attendances was removed.');
    }
    // the activities, their schedules and days
    ActivityTables::update($command);
    // the normal forms: no column that repeats another (or what other rows say), the Time In and Time Out as rows of their own
    NormalizedTables::update($command);
    // the profile pictures: from avatars to profiles
    $disk = Storage::disk('local');
    $pictures = collect($disk->files(User::OLD_AVATAR_DIRECTORY))
        ->filter(fn (string $path) => $disk->move($path, User::AVATAR_DIRECTORY.'/'.basename($path)))->count();
    if ($pictures > 0) {
        $command->info("{$pictures} profile picture(s) moved to storage/app/private/profiles.");
    }
    if ($disk->directoryExists(User::OLD_AVATAR_DIRECTORY) && $disk->allFiles(User::OLD_AVATAR_DIRECTORY) === []) {
        $disk->deleteDirectory(User::OLD_AVATAR_DIRECTORY);
    }
    // the activities' pictures and check-in photos, each in its activity's folder
    if (Schema::hasTable('attendances') && ($moved = ActivityFiles::organize()) > 0) {
        $command->info("{$moved} photo(s) moved to the folder of their activity (storage/app/private/activities).");
    }
};

$rebuildOldNotificationsTable = function ($command): void {
    if (Schema::hasTable('notifications') && Schema::hasColumn('notifications', 'notifiable_id')) {
        Schema::drop('notifications');
        (require database_path('migrations/2026_11_26_000015_create_notifications_table.php'))->up();
        $command->info('The notifications table was made again in its new form (the old notifications were removed).');
    }
};

// The Security Monitor was removed: its blocked_ips table goes, with the record of its migration (the file is gone, and
// a recorded migration without a file would make migrate:adopt-clean take the database for an old one).
$dropSecurityMonitor = function ($command): void {
    if (Schema::hasTable('blocked_ips')) {
        Schema::drop('blocked_ips');
        $command->info('The blocked IP addresses table was removed (the Security Monitor is gone).');
    }
    DB::table('migrations')->where('migration', '2026_12_06_000003_create_blocked_ips_table')->delete();
    if (Schema::hasTable('system_settings')) {
        DB::table('system_settings')->where('key', 'blocked_ips')->delete();
    }
};

// A database made with the old step-by-step migrations (database/migrations-legacy): runs the ones it has not had
// yet, then records the clean create_* migrations (database/migrations) as run. Its data is kept. Once per database.
Artisan::command('migrate:adopt-clean', function () use ($rebuildOldNotificationsTable, $addReportFilterRole, $dropSecurityMonitor) {
    if (! Schema::hasTable('migrations')) {
        $this->info('This database has no migrations yet: run php artisan migrate.');

        return 0;
    }

    // first: the check below compares the recorded migrations with the files
    $dropSecurityMonitor($this);
    DB::table('migrations')->where('migration', '2026_11_26_000005_create_user_program_table')->delete();

    // the clean create_* migrations that stand for the old ones (newer migrations are run normally afterwards)
    $clean = collect(File::files(database_path('migrations')))
        ->map(fn ($file) => $file->getFilenameWithoutExtension())
        ->filter(fn (string $name) => str_starts_with($name, '0001_01_01_') || str_starts_with($name, '2026_11_26_'))
        ->sort()
        ->values();
    $recorded = DB::table('migrations')->pluck('migration');
    $known = collect(File::files(database_path('migrations')))->map(fn ($file) => $file->getFilenameWithoutExtension())->merge(ActivityTables::OLD_MIGRATIONS);
    if ($recorded->diff($known)->isEmpty()) {
        ActivityTables::rename($this);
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
    ActivityTables::rename($this);

    $rebuildOldNotificationsTable($this);

    // then the migrations newer than the clean ones (e.g. report_filters)
    $this->call('migrate', ['--force' => true]);
    $addReportFilterRole($this);

    $this->info('Done: the clean migrations are recorded as run. Your data is unchanged.');

    return 0;
})->purpose('Switch a database made with the old migrations to the clean create_* migrations (keeps its data)');
