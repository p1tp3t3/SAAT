<?php

use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\Modules\ActivityOrganizer\ActivityOrganizerController;
use App\Http\Controllers\Modules\Admin\ActivityLogController;
use App\Http\Controllers\Modules\Admin\BackupController;
use App\Http\Controllers\Modules\Admin\EnrollmentController;
use App\Http\Controllers\Modules\Admin\ProgramController;
use App\Http\Controllers\Modules\Admin\SchoolYearController;
use App\Http\Controllers\Modules\Admin\SecurityMonitorController;
use App\Http\Controllers\Modules\Admin\SessionController;
use App\Http\Controllers\Modules\Admin\StudentBulkUpdateController;
use App\Http\Controllers\Modules\Admin\SystemReportController;
use App\Http\Controllers\Modules\Admin\UserController;
use App\Http\Controllers\Modules\DashboardController;
use App\Http\Controllers\Modules\Participant\ParticipantController;
use App\Http\Controllers\Modules\ProgramHead\ProgramHeadController;
use App\Http\Controllers\Modules\Shared\ActivityController;
use App\Http\Controllers\Modules\Shared\AttendanceController;
use App\Http\Controllers\Modules\Shared\KioskController;
use App\Http\Controllers\Modules\Shared\NotificationController;
use App\Http\Controllers\Modules\Shared\Report\AnalyticsController;
use App\Http\Controllers\Modules\Shared\Report\RecordReportController;
use App\Http\Controllers\Modules\Shared\Report\ReportController;
use App\Http\Controllers\Modules\Shared\Report\ReportGeneratorController;
use App\Http\Controllers\Modules\Shared\Report\SettingsController;
use App\Http\Controllers\Modules\Shared\StudentProfileController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Landing/Index'))->name('home');

// maintenance mode (App\Support\Maintenance): where everyone but the administrators is sent while it runs
Route::get('/maintenance', [MaintenanceController::class, 'show'])->name('maintenance');
// its state (the pages re-check it when a live update may have been missed)
Route::get('/maintenance/status', [MaintenanceController::class, 'status'])->name('maintenance.status');

// One dashboard address for every role (the page shown depends on the role).
Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

// Participant pages
Route::middleware(['auth', 'role:Participant'])->group(function () {
    // the profile: a view of the student's details; only the profile picture is changed (API)
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::post('/profile/photo', [ProfileController::class, 'updatePhoto'])->name('profile.photo.update');
    Route::delete('/profile/photo', [ProfileController::class, 'destroyPhoto'])->name('profile.photo.destroy');

    Route::redirect('/participant', '/dashboard')->name('participant.home');
    Route::get('/participant/scanner', [ParticipantController::class, 'scanner'])->name('participant.scanner');
    Route::get('/participant/history', [ParticipantController::class, 'history'])->name('participant.history');
    Route::get('/participant/activities', [ParticipantController::class, 'activities'])->name('participant.activities.index');
    Route::get('/participant/activities/{activity}', [ParticipantController::class, 'show'])->name('participant.activities.show');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    // Generate Report (activity organizers and program heads): the filters, then the PDF
    Route::get('/reports/generate', [ReportGeneratorController::class, 'page'])->name('reports.generate');
    Route::post('/reports/filters', [ReportGeneratorController::class, 'store'])->name('reports.filters.store');
    Route::delete('/reports/filters/{filter}', [ReportGeneratorController::class, 'destroy'])->name('reports.filters.destroy');
    Route::get('/reports/filters/{filter}/pdf', [ReportGeneratorController::class, 'pdf'])->name('reports.filters.pdf');
    // one student's or one activity's report (the Generate Report button on its page)
    Route::get('/reports/students/{user}/pdf', [RecordReportController::class, 'student'])->name('reports.student.pdf');
    Route::get('/reports/activities/{activity}/pdf', [RecordReportController::class, 'activity'])->name('reports.activity.pdf');
    // a student's profile (About; Analytics for activity organizers and program heads): administrators, activity
    // organizers (their activities' students) and program heads (their programs' students)
    Route::get('/students/{user}', [StudentProfileController::class, 'show'])->name('students.profile');
    // profile pictures, for signed-in users (avatars in menus and lists)
    Route::get('/users/{user}/photo', [ProfileController::class, 'photo'])->name('users.photo');
    // deleting notifications: one, or all of them
    Route::delete('/notifications', [NotificationController::class, 'clear'])->name('notifications.clear');
    // marking them read: all, or one (opening it)
    Route::post('/notifications/read', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->whereNumber('notification')->name('notifications.read');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->whereNumber('notification')->name('notifications.destroy');
    // an activity's poster or venue photo (kind: poster | venue)
    Route::get('/activities/{activity}/images/{kind}', [ActivityController::class, 'image'])->whereIn('kind', ['poster', 'venue'])->name('activities.image');
    Route::post('/activities/{activity}/attendance/scan', [AttendanceController::class, 'scan'])->name('activities.attendance.scan');
    Route::post('/admin/activities/{activity}/attendance/scan', [AttendanceController::class, 'scan'])->name('admin.activities.attendance.scan');
});

// The attendance kiosk: a screen at the venue, without signing in, by its signed link only (App\Support\KioskLink:
// staff get it with "Open Kiosk"; it cannot be guessed and expires a day after the activity's last day)
Route::middleware('signed')->prefix('kiosk/{activity}')->name('kiosk.')->group(function () {
    Route::get('/', [KioskController::class, 'show'])->name('show');
    Route::get('feed', [KioskController::class, 'feed'])->middleware('throttle:live-feeds')->name('feed');
    Route::get('photos/{attendance}/{type?}', [KioskController::class, 'photo'])->whereIn('type', ['in', 'out'])->name('photo');
});

// Program Head pages (read-only, their own program)
Route::middleware(['auth', 'verified', 'can:viewProgramHead'])->prefix('program-head')->name('program-head.')->group(function () {
    Route::get('attendance', [ProgramHeadController::class, 'attendance'])->name('attendance');
    Route::get('attendance/{activity}', [ProgramHeadController::class, 'activity'])->name('activity');
    Route::get('students', [ProgramHeadController::class, 'students'])->name('students');
    Route::get('students/{user}/analytics', [AnalyticsController::class, 'participant'])->name('students.analytics');
    Route::get('analytics', [ProgramHeadController::class, 'analytics'])->middleware('report.filter')->name('analytics');
});

// Activities and their attendance: activity organizers + administrators
Route::middleware(['auth', 'verified', 'can:viewOrganizerAccess'])->prefix('admin')->name('admin.')->group(function () {
    Route::redirect('/', '/dashboard')->name('dashboard');

    Route::resource('activities', ActivityController::class);
    Route::post('activities/{activity}/activate', [ActivityController::class, 'activate'])->name('activities.activate');
    Route::post('activities/{activity}/restore', [ActivityController::class, 'restore'])->name('activities.restore');
    Route::post('activities/{activity}/force-start', [ActivityController::class, 'forceStart'])->name('activities.force-start');
    Route::post('activities/{activity}/force-stop', [ActivityController::class, 'forceStop'])->name('activities.force-stop');
    Route::post('activities/{activity}/complete', [ActivityController::class, 'complete'])->name('activities.complete');
    Route::post('activities/{activity}/cancel', [ActivityController::class, 'cancel'])->name('activities.cancel');

    // "Open Kiosk": to the kiosk's signed link (KioskLink)
    Route::get('activities/{activity}/kiosk', [KioskController::class, 'open'])->name('activities.kiosk');
    Route::get('activities/{activity}/attendance/updates', [AttendanceController::class, 'updates'])->middleware('throttle:live-feeds')->name('activities.attendance.updates');
    Route::get('activities/{activity}/attendance/{attendance}/photo/{type?}', [AttendanceController::class, 'photo'])->name('activities.attendance.photo');
    Route::get('activities/{activity}/analytics', [AnalyticsController::class, 'activity'])->name('activities.analytics');
});

// Programs: administrators manage them (below), activity organizers only view them
Route::middleware(['auth', 'verified', 'can:viewPrograms'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('programs', [ProgramController::class, 'index'])->name('programs.index');
    Route::get('programs/{program}', [ProgramController::class, 'show'])->whereNumber('program')->name('programs.show');
});

// Activity organizer-only pages: their participants, analytics and reports (administrators do not have them)
Route::middleware(['auth', 'verified', 'can:viewActivityOrganizer'])->prefix('admin')->name('admin.')->group(function () {
    // a student's analytics: for activity organizers (students of their activities)
    Route::get('participants/{user}/analytics', [AnalyticsController::class, 'participant'])->name('participants.analytics');
    // the activity organizer's participants and analytics (their activities; administrators do not have them)
    Route::get('participants', [ActivityOrganizerController::class, 'participants'])->name('participants.index');
    Route::get('analytics', [ActivityOrganizerController::class, 'analytics'])->middleware('report.filter')->name('analytics');
});

// the activity organizers' Reports pages (attendance and activities); they share one filter (RememberReportFilter)
Route::middleware(['auth', 'verified', 'can:viewActivityOrganizer', 'report.filter'])->prefix('admin/reports')->name('admin.reports.')->group(function () {
    Route::get('/', [ReportController::class, 'summary'])->name('summary');
    Route::get('attendance', [ReportController::class, 'attendance'])->name('attendance');
    Route::get('activities', [ReportController::class, 'activities'])->name('activities');
});

// the administrators' Reports: users, and security and logs (attendance and activities are the activity organizers');
// they share the report filter (RememberReportFilter)
Route::middleware(['auth', 'verified', 'can:viewAdmin', 'report.filter'])->prefix('admin/system-reports')->name('admin.system-reports.')->group(function () {
    Route::get('users', [SystemReportController::class, 'users'])->name('users');
    Route::get('security', [SystemReportController::class, 'security'])->name('security');
});

// Administrator-only pages
Route::middleware(['auth', 'verified', 'can:viewAdmin'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('programs', ProgramController::class)->except(['index', 'show']);
    Route::post('programs/{program}/restore', [ProgramController::class, 'restore'])->name('programs.restore');

    // the list of school years (created automatically); only their semester dates are edited
    // the Security Monitor: sign-in attacks and locks right now, the security checks, the live feed
    Route::get('security-monitor', [SecurityMonitorController::class, 'index'])->name('security.index');
    Route::get('security-monitor/logs/{log}', [SecurityMonitorController::class, 'show'])->whereNumber('log')->name('security.logs.show');
    Route::post('security-monitor/unlock', [SecurityMonitorController::class, 'unlock'])->middleware('throttle:30,1')->name('security.unlock');
    Route::post('security-monitor/blocked-ips', [SecurityMonitorController::class, 'block'])->middleware('throttle:30,1')->name('security.block');
    Route::delete('security-monitor/blocked-ips', [SecurityMonitorController::class, 'unblock'])->middleware('throttle:30,1')->name('security.unblock');

    Route::get('school-years', [SchoolYearController::class, 'index'])->name('school-years.index');
    Route::put('school-years/{schoolYear}/semesters', [SchoolYearController::class, 'updateSemesters'])->name('school-years.semesters.update');

    // a student's enrollment history (program + year level per semester)
    Route::post('users/{user}/enrollments', [EnrollmentController::class, 'store'])->name('users.enrollments.store');
    Route::delete('users/{user}/enrollments/{enrollment}', [EnrollmentController::class, 'destroy'])->name('users.enrollments.destroy');

    Route::get('users/import-template/{format}', [UserController::class, 'downloadImportTemplate'])
        ->whereIn('format', ['csv', 'xlsx'])
        ->name('users.import-template');
    Route::post('users/import', [UserController::class, 'import'])->name('users.import');
    Route::get('users/import/{token}', [UserController::class, 'importPreview'])->name('users.import.preview');
    Route::patch('users/import/{token}/rows/{row}', [UserController::class, 'updateImportRow'])->whereNumber('row')->name('users.import.rows.update');
    Route::post('users/import/{token}/commit', [UserController::class, 'commitImport'])->name('users.import.commit');
    Route::get('users/import/batches/{batch}', [UserController::class, 'importProgress'])->name('users.import.progress');
    Route::delete('users/import/batches/{batch}', [UserController::class, 'cancelImportBatch'])->name('users.import.batch.cancel');
    Route::get('users/import/batches/{batch}/finish', [UserController::class, 'finishImport'])->name('users.import.finish');
    Route::delete('users/import/{token}', [UserController::class, 'cancelImport'])->name('users.import.cancel');
    Route::get('users/import-errors/{token}', [UserController::class, 'downloadImportErrors'])->name('users.import-errors');
    // bulk update of students' program and year level (ID Number, Program, Year Level): upload, review, save
    Route::get('users/bulk-update/template/{format}', [StudentBulkUpdateController::class, 'template'])->whereIn('format', ['csv', 'xlsx'])->name('users.bulk-update.template');
    Route::post('users/bulk-update', [StudentBulkUpdateController::class, 'upload'])->name('users.bulk-update');
    Route::get('users/bulk-update/batches/{batch}', [StudentBulkUpdateController::class, 'progress'])->name('users.bulk-update.progress');
    Route::delete('users/bulk-update/batches/{batch}', [StudentBulkUpdateController::class, 'stop'])->name('users.bulk-update.stop');
    Route::get('users/bulk-update/batches/{batch}/finish', [StudentBulkUpdateController::class, 'finish'])->name('users.bulk-update.finish');
    Route::get('users/bulk-update/{token}', [StudentBulkUpdateController::class, 'preview'])->name('users.bulk-update.preview');
    Route::post('users/bulk-update/{token}/commit', [StudentBulkUpdateController::class, 'commit'])->name('users.bulk-update.commit');
    Route::delete('users/bulk-update/{token}', [StudentBulkUpdateController::class, 'cancel'])->name('users.bulk-update.cancel');
    Route::resource('users', UserController::class);
    Route::post('users/{user}/assign-role', [UserController::class, 'assignRole'])->name('users.assign-role');
    Route::patch('users/{user}/active', [UserController::class, 'setActive'])->name('users.active');

    // what every user did (changes and sign-ins)
    // one of the administrators' reports: it shares the report filter (RememberReportFilter)
    Route::get('activity-logs', [ActivityLogController::class, 'index'])->middleware('report.filter')->name('activity-logs.index');

    // participants' signed-in devices (one at a time); signing a participant out
    Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
    Route::delete('sessions/{user}', [SessionController::class, 'destroy'])->name('sessions.destroy');

    // backups of the database and the uploaded files
    Route::get('backups', [BackupController::class, 'index'])->name('backups.index');
    Route::post('backups', [BackupController::class, 'store'])->name('backups.store');
    Route::get('backups/{backup}', [BackupController::class, 'download'])->where('backup', '[A-Za-z0-9._-]+')->name('backups.download');
    Route::delete('backups/{backup}', [BackupController::class, 'destroy'])->where('backup', '[A-Za-z0-9._-]+')->name('backups.destroy');

    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [SettingsController::class, 'index'])->name('index');
        Route::post('/clear-cache', [SettingsController::class, 'clearCache'])->name('clear-cache');
        // maintenance mode: on (now or scheduled, with a reason) or off
        Route::put('/maintenance', [SettingsController::class, 'maintenance'])->name('maintenance');
        // email (SMTP): the server, the account and the sender; a test email
        Route::put('/mail', [SettingsController::class, 'mail'])->name('mail');
        Route::post('/mail/test', [SettingsController::class, 'testMail'])->middleware('throttle:6,1')->name('mail.test');
        // the administrators' sign-in page: its key
        Route::put('/admin-login', [SettingsController::class, 'adminLogin'])->name('admin-login');
        Route::get('logs', [SettingsController::class, 'logs'])->name('logs');
    });
});

require __DIR__.'/auth.php';
