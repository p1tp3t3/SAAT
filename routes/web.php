<?php

use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\Modules\ActivityOrganizer\ActivityOrganizerController;
use App\Http\Controllers\Modules\Admin\AccountController;
use App\Http\Controllers\Modules\Admin\ActivityLogController;
use App\Http\Controllers\Modules\Admin\BackupController;
use App\Http\Controllers\Modules\Admin\EnrollmentController;
use App\Http\Controllers\Modules\Admin\ProgramController;
use App\Http\Controllers\Modules\Admin\SchoolYearController;
use App\Http\Controllers\Modules\Admin\SessionController;
use App\Http\Controllers\Modules\Admin\StudentBulkUpdateController;
use App\Http\Controllers\Modules\Admin\SystemReportController;
use App\Http\Controllers\Modules\Admin\UserController;
use App\Http\Controllers\Modules\DashboardController;
use App\Http\Controllers\Modules\ProgramHead\ProgramHeadController;
use App\Http\Controllers\Modules\Shared\ActivityController;
use App\Http\Controllers\Modules\Shared\ActivitySeriesController;
use App\Http\Controllers\Modules\Shared\AttendanceController;
use App\Http\Controllers\Modules\Shared\AttendanceRequestController;
use App\Http\Controllers\Modules\Shared\KioskController;
use App\Http\Controllers\Modules\Shared\KioskManagementController;
use App\Http\Controllers\Modules\Shared\NotificationController;
use App\Http\Controllers\Modules\Shared\Report\AnalyticsController;
use App\Http\Controllers\Modules\Shared\Report\RecordReportController;
use App\Http\Controllers\Modules\Shared\Report\ReportController;
use App\Http\Controllers\Modules\Shared\Report\ReportExportController;
use App\Http\Controllers\Modules\Shared\Report\ReportGeneratorController;
use App\Http\Controllers\Modules\Shared\Report\SettingsController;
use App\Http\Controllers\Modules\Shared\StudentProfileController;
use App\Http\Controllers\Modules\Student\StudentController;
use App\Http\Controllers\ProfileController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Landing/Index'))->name('home');

// maintenance mode (App\Support\Maintenance): where everyone but the administrators is sent while it runs
Route::prefix('maintenance')->group(function () {
    Route::get('/', [MaintenanceController::class, 'show'])->name('maintenance');
    // its state (the pages re-check it when a live update may have been missed)
    Route::get('status', [MaintenanceController::class, 'status'])->name('maintenance.status');
});

// The attendance kiosk: a screen at the venue, without signing in, by its signed link only (App\Support\KioskLink:
// its organizer gets it from Kiosk Management; it cannot be guessed)
Route::middleware('signed')->prefix('kiosk')->name('kiosk.')->group(function () {
    // a kiosk: its screen, starting it on a device, its feed
    Route::prefix('terminals/{kiosk}')->whereNumber('kiosk')->group(function () {
        Route::get('/', [KioskController::class, 'show'])->name('show');
        Route::post('/', [KioskController::class, 'start'])->name('start');
        Route::get('feed', [KioskController::class, 'feed'])->middleware('throttle:live-feeds')->name('feed');
        Route::post('location', [KioskController::class, 'locate'])->name('location');
    });
    Route::get('{activity}/photos/{attendance}/{type?}', [KioskController::class, 'photo'])->whereIn('type', ['in', 'out'])->name('photo');
    // a student without internet on their phone: their ID number and photo, for an organizer to approve
    Route::post('{activity}/attendance', [KioskController::class, 'submit'])->name('submit');
});

// one's own profile picture (API): students on My Profile, and every new account on the account setup page
Route::middleware('auth')->prefix('profile/photo')->name('profile.photo.')->group(function () {
    Route::post('/', [ProfileController::class, 'updatePhoto'])->name('update');
    Route::delete('/', [ProfileController::class, 'destroyPhoto'])->name('destroy');
});

// Student pages (the Student role)
Route::middleware(['auth', 'can:viewStudent'])->group(function () {
    // the profile: a view of the student's details; only the profile picture is changed (above)
    Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');

    Route::prefix('student')->name('student.')->group(function () {
        Route::redirect('/', '/dashboard')->name('home');
        Route::get('scanner', [StudentController::class, 'scanner'])->name('scanner');
        Route::get('history', [StudentController::class, 'history'])->name('history');
        Route::get('activities', [StudentController::class, 'activities'])->name('activities.index');
        Route::get('activities/{activity}', [StudentController::class, 'show'])->name('activities.show');
        // the kiosks on standby, for the map (API)
        Route::get('activities/{activity}/kiosks', [StudentController::class, 'kiosks'])->middleware('throttle:live-feeds')->name('activities.kiosks');
    });
});

// the old addresses (/participant/...): QR codes already printed still open the activity, with their ?scan=1&code=
Route::get('participant/{path?}', fn (Request $request, ?string $path = null) => redirect('/student'.($path ? '/'.$path : '').($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301))
    ->where('path', '.*');

// Everyone signed in (each page checks what the role may see)
Route::middleware(['auth', 'verified'])->group(function () {
    // One dashboard address for every role (the page shown depends on the role).
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        // deleting: one, or all of them
        Route::delete('/', [NotificationController::class, 'clear'])->name('clear');
        Route::delete('{notification}', [NotificationController::class, 'destroy'])->whereNumber('notification')->name('destroy');
        // marking them read: all, or one (opening it)
        Route::post('read', [NotificationController::class, 'markAllRead'])->name('read-all');
        Route::post('{notification}/read', [NotificationController::class, 'markRead'])->whereNumber('notification')->name('read');
    });

    Route::prefix('reports')->name('reports.')->group(function () {
        // Generate Report (activity organizers and program heads): the filters, then the PDF
        Route::get('generate', [ReportGeneratorController::class, 'page'])->name('generate');
        Route::prefix('filters')->name('filters.')->group(function () {
            Route::post('/', [ReportGeneratorController::class, 'store'])->name('store');
            Route::delete('{filter}', [ReportGeneratorController::class, 'destroy'])->name('destroy');
            // (each report is made in the queue: GenerateReportJob; then reports.exports.*)
            Route::post('{filter}/generate', [ReportGeneratorController::class, 'generate'])->name('generate');
        });
        // one student's or one activity's report (the Generate Report button on its page)
        Route::post('students/{user}/generate', [RecordReportController::class, 'student'])->name('students.generate');
        Route::post('activities/{activity}/generate', [RecordReportController::class, 'activity'])->name('activities.generate');
        // a report being made in the queue: its progress (0-100 %), then its PDF
        Route::get('exports/{export}', [ReportExportController::class, 'show'])->whereUuid('export')->name('exports.show');
        Route::get('exports/{export}/file', [ReportExportController::class, 'file'])->whereUuid('export')->name('exports.file');
    });

    Route::prefix('activities/{activity}')->name('activities.')->group(function () {
        // an activity's poster or venue photo (kind: poster | venue)
        Route::get('images/{kind}', [ActivityController::class, 'image'])->whereIn('kind', ['poster', 'venue'])->name('image');
        Route::post('attendance/scan', [AttendanceController::class, 'scan'])->name('attendance.scan');
    });

    // a student's profile (About; Analytics for activity organizers and program heads): administrators, activity
    // organizers (their activities' students) and program heads (their programs' students)
    Route::get('students/{user}', [StudentProfileController::class, 'show'])->name('students.profile');
    // profile pictures, for signed-in users (avatars in menus and lists)
    Route::get('users/{user}/photo', [ProfileController::class, 'photo'])->name('users.photo');
});

// Program Head pages (read-only, their own program)
Route::middleware(['auth', 'verified', 'can:viewProgramHead'])->prefix('program-head')->name('program-head.')->group(function () {
    Route::get('attendance', [ProgramHeadController::class, 'attendance'])->name('attendance');
    Route::get('attendance/{activity}', [ProgramHeadController::class, 'activity'])->name('activity');
    Route::get('students', [ProgramHeadController::class, 'students'])->name('students');
    Route::get('students/{user}/analytics', [AnalyticsController::class, 'student'])->name('students.analytics');
    // analytics and reports share one filter (RememberReportFilter); the reports: the activities for their programs
    // and their programs' students (App\Support\ReportScope)
    Route::middleware('report.filter')->group(function () {
        Route::get('analytics', [ProgramHeadController::class, 'analytics'])->name('analytics');
        Route::prefix('reports')->name('reports.')->group(function () {
            Route::get('/', [ReportController::class, 'summary'])->name('summary');
            Route::get('attendance', [ReportController::class, 'attendance'])->name('attendance');
            Route::get('activities', [ReportController::class, 'activities'])->name('activities');
        });
    });
});

// Staff pages shared by roles (each group says who can open it): activities, kiosks, attendance requests, programs
Route::middleware(['auth', 'verified'])->group(function () {
    // Activities and their attendance: activity organizers and program heads, not administrators (system administrators)
    Route::middleware('can:viewActivities')->group(function () {
        // a reusable activity and its schedules (each schedule: the routes below)
        Route::post('activities/series', [ActivitySeriesController::class, 'store'])->name('activities.series.store');
        Route::prefix('activities/series/{series}')->name('activities.series.')->group(function () {
            Route::put('/', [ActivitySeriesController::class, 'update'])->name('update');
            Route::get('/', [ActivitySeriesController::class, 'show'])->name('show');
            // a new schedule, on its own page (filled in from the latest one; ?date=Y-m-d: on that date)
            Route::get('schedules/create', [ActivitySeriesController::class, 'createSchedule'])->name('schedules.create');
            // its analytics across its schedules (the activity organizer or program head who runs it)
            Route::get('analytics', [AnalyticsController::class, 'series'])->name('analytics');
            Route::post('analytics/generate', [AnalyticsController::class, 'generateSeries'])->name('analytics.generate');
            Route::post('archive', [ActivitySeriesController::class, 'archive'])->name('archive');
            Route::post('restore', [ActivitySeriesController::class, 'restore'])->name('restore');
            Route::delete('/', [ActivitySeriesController::class, 'destroy'])->name('destroy');
        });
        Route::resource('activities', ActivityController::class)->except('create');
        Route::prefix('activities/{activity}')->name('activities.')->group(function () {
            Route::post('activate', [ActivityController::class, 'activate'])->name('activate');
            Route::post('force-start', [ActivityController::class, 'forceStart'])->name('force-start');
            Route::post('force-stop', [ActivityController::class, 'forceStop'])->name('force-stop');
            Route::post('complete', [ActivityController::class, 'complete'])->name('complete');
            Route::post('cancel', [ActivityController::class, 'cancel'])->name('cancel');

            // its organizer's kiosks, for its map and attendance log (Kiosk Management: below)
            Route::get('kiosks', [KioskManagementController::class, 'activity'])->name('kiosks');
            Route::get('attendance/updates', [AttendanceController::class, 'updates'])->middleware('throttle:live-feeds')->name('attendance.updates');
            Route::get('attendance/{attendance}/photo/{type?}', [AttendanceController::class, 'photo'])->name('attendance.photo');
            Route::get('analytics', [AnalyticsController::class, 'activity'])->name('analytics');
        });
    });

    // Kiosk Management: one's own kiosks, used at all of one's activities (who can create activities)
    Route::middleware('can:viewOrganizerAccess')->prefix('kiosks')->name('kiosks.')->group(function () {
        Route::get('/', [KioskManagementController::class, 'index'])->name('index');
        Route::post('/', [KioskManagementController::class, 'store'])->name('store');
        Route::get('{kiosk}/attendance', [KioskManagementController::class, 'attendance'])->whereNumber('kiosk')->name('attendance');
        Route::post('{kiosk}/disconnect', [KioskManagementController::class, 'disconnect'])->whereNumber('kiosk')->name('disconnect');
        Route::delete('{kiosk}', [KioskManagementController::class, 'destroy'])->whereNumber('kiosk')->name('destroy');
    });

    // the attendance sent at the kiosk by ID number: approved, or rejected with a reason (organizers; the controller checks)
    Route::middleware('can:viewOrganizerAccess')->prefix('attendance-requests')->name('attendance-requests.')->group(function () {
        Route::get('/', [AttendanceRequestController::class, 'index'])->name('index');
        Route::get('{attendanceRequest}/photo', [AttendanceRequestController::class, 'photo'])->name('photo');
        Route::post('{attendanceRequest}/approve', [AttendanceRequestController::class, 'approve'])->name('approve');
        Route::post('{attendanceRequest}/reject', [AttendanceRequestController::class, 'reject'])->name('reject');
    });

    // Programs: activity organizers view them, administrators also manage them
    Route::middleware('can:viewPrograms')->prefix('programs')->name('programs.')->group(function () {
        Route::get('/', [ProgramController::class, 'index'])->name('index');
        Route::get('{program}', [ProgramController::class, 'show'])->whereNumber('program')->name('show');
    });
    Route::middleware('can:viewAdmin')->group(function () {
        Route::resource('programs', ProgramController::class)->except(['index', 'show']);
        Route::post('programs/{program}/restore', [ProgramController::class, 'restore'])->name('programs.restore');
    });

});

// Activity organizer pages: their students, analytics and reports (administrators do not have them)
Route::middleware(['auth', 'verified', 'can:viewActivityOrganizer'])->prefix('organizer')->name('organizer.')->group(function () {
    Route::get('students', [ActivityOrganizerController::class, 'students'])->name('students.index');
    // a student's analytics (students of their activities)
    Route::get('students/{user}/analytics', [AnalyticsController::class, 'student'])->name('students.analytics');

    // analytics and reports share one filter (RememberReportFilter)
    Route::middleware('report.filter')->group(function () {
        Route::get('analytics', [ActivityOrganizerController::class, 'analytics'])->name('analytics');
        Route::prefix('reports')->name('reports.')->group(function () {
            Route::get('/', [ReportController::class, 'summary'])->name('summary');
            Route::get('attendance', [ReportController::class, 'attendance'])->name('attendance');
            Route::get('activities', [ReportController::class, 'activities'])->name('activities');
        });
    });
});

// the old staff addresses (/admin/activities/..., /admin/students, ...): saved links and notifications still open the page
Route::middleware('auth')->prefix('admin')->group(function () {
    $old = fn (string $to) => fn (Request $request, ?string $path = null) => redirect($to.($path ? '/'.$path : '').($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301);
    foreach (['activities' => '/activities', 'kiosks' => '/kiosks', 'attendance-requests' => '/attendance-requests', 'programs' => '/programs', 'students' => '/organizer/students', 'analytics' => '/organizer/analytics', 'reports' => '/organizer/reports'] as $from => $to) {
        Route::get($from.'/{path?}', $old($to))->where('path', '.*');
    }
});

// Administrator pages: /admin/..., named admin.... (the dashboard redirect: every staff role)
Route::middleware(['auth', 'verified'])->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('can:viewOrganizerAccess')->group(function () {
        Route::redirect('/', '/dashboard')->name('dashboard');
    });

    // Administrator-only pages
    Route::middleware('can:viewAdmin')->group(function () {
        // their reports: users, and what every user did (changes and sign-ins); they share the
        // report filter (RememberReportFilter)
        Route::middleware('report.filter')->group(function () {
            Route::get('system-reports/users', [SystemReportController::class, 'users'])->name('system-reports.users');
            Route::get('activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
        });

        // the list of school years (created automatically); only their semester dates are edited
        Route::prefix('school-years')->name('school-years.')->group(function () {
            Route::get('/', [SchoolYearController::class, 'index'])->name('index');
            Route::put('{schoolYear}/semesters', [SchoolYearController::class, 'updateSemesters'])->name('semesters.update');
        });

        // before the users resource: "import" and "bulk-update" are not a {user}
        Route::prefix('users')->name('users.')->group(function () {
            // importing users: upload, review, save
            Route::get('import-template/{format}', [UserController::class, 'downloadImportTemplate'])->whereIn('format', ['csv', 'xlsx'])->name('import-template');
            Route::get('import-errors/{token}', [UserController::class, 'downloadImportErrors'])->name('import-errors');
            Route::post('import', [UserController::class, 'import'])->name('import');
            Route::prefix('import')->name('import.')->group(function () {
                Route::get('batches/{batch}', [UserController::class, 'importProgress'])->name('progress');
                Route::delete('batches/{batch}', [UserController::class, 'cancelImportBatch'])->name('batch.cancel');
                Route::get('batches/{batch}/finish', [UserController::class, 'finishImport'])->name('finish');
                Route::get('{token}', [UserController::class, 'importPreview'])->name('preview');
                Route::patch('{token}/rows/{row}', [UserController::class, 'updateImportRow'])->whereNumber('row')->name('rows.update');
                Route::post('{token}/commit', [UserController::class, 'commitImport'])->name('commit');
                Route::delete('{token}', [UserController::class, 'cancelImport'])->name('cancel');
            });

            // bulk update of students' program and year level (ID Number, Program, Year Level): upload, review, save
            Route::post('bulk-update', [StudentBulkUpdateController::class, 'upload'])->name('bulk-update');
            Route::prefix('bulk-update')->name('bulk-update.')->group(function () {
                Route::get('template/{format}', [StudentBulkUpdateController::class, 'template'])->whereIn('format', ['csv', 'xlsx'])->name('template');
                Route::get('batches/{batch}', [StudentBulkUpdateController::class, 'progress'])->name('progress');
                Route::delete('batches/{batch}', [StudentBulkUpdateController::class, 'stop'])->name('stop');
                Route::get('batches/{batch}/finish', [StudentBulkUpdateController::class, 'finish'])->name('finish');
                Route::get('{token}', [StudentBulkUpdateController::class, 'preview'])->name('preview');
                Route::post('{token}/commit', [StudentBulkUpdateController::class, 'commit'])->name('commit');
                Route::delete('{token}', [StudentBulkUpdateController::class, 'cancel'])->name('cancel');
            });
        });
        Route::resource('users', UserController::class);
        Route::prefix('users/{user}')->name('users.')->group(function () {
            Route::post('assign-role', [UserController::class, 'assignRole'])->name('assign-role');
            // the password back to "{ID number}-{last name}", to be changed at the next sign-in
            Route::post('reset-password', [UserController::class, 'resetPassword'])->name('reset-password');
            Route::patch('active', [UserController::class, 'setActive'])->name('active');
            // a student's enrollment history (program + year level per semester)
            Route::post('enrollments', [EnrollmentController::class, 'store'])->name('enrollments.store');
        });

        // students' signed-in devices (one at a time); signing a student out
        Route::prefix('sessions')->name('sessions.')->group(function () {
            Route::get('/', [SessionController::class, 'index'])->name('index');
            Route::delete('{user}', [SessionController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('backups')->name('backups.')->group(function () {
            Route::get('/', [BackupController::class, 'index'])->name('index');
            Route::post('/', [BackupController::class, 'store'])->name('store');
            Route::get('{backup}', [BackupController::class, 'download'])->where('backup', '[A-Za-z0-9._-]+')->name('download');
            Route::delete('{backup}', [BackupController::class, 'destroy'])->where('backup', '[A-Za-z0-9._-]+')->name('destroy');
        });

        // Account Settings: their own account (the picture: profile.photo.*)
        Route::prefix('account')->name('account.')->group(function () {
            Route::get('/', [AccountController::class, 'show'])->name('show');
            Route::put('/', [AccountController::class, 'update'])->name('update');
            Route::put('password', [AccountController::class, 'password'])->name('password');
        });

        Route::prefix('settings')->name('settings.')->group(function () {
            Route::get('/', [SettingsController::class, 'index'])->name('index');
            Route::post('/clear-cache', [SettingsController::class, 'clearCache'])->name('clear-cache');
            // maintenance mode: on (now or scheduled, with a reason) or off
            Route::put('/maintenance', [SettingsController::class, 'maintenance'])->name('maintenance');
            // email (SMTP): the server, the account and the sender; a test email
            Route::put('/mail', [SettingsController::class, 'mail'])->name('mail');
            Route::post('/mail/test', [SettingsController::class, 'testMail'])->middleware('throttle:6,1')->name('mail.test');
            // the default location: where the maps start and new activity days are placed
            Route::put('/location', [SettingsController::class, 'location'])->name('location');
            // the administrators' sign-in page: its key
            Route::put('/admin-login', [SettingsController::class, 'adminLogin'])->name('admin-login');
            Route::get('logs', [SettingsController::class, 'logs'])->name('logs');
        });
    });
});

require __DIR__.'/auth.php';
