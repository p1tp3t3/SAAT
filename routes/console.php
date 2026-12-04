<?php

use App\Services\SchoolYearService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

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
