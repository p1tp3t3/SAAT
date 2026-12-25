<?php

use App\Http\Controllers\Modules\Shared\Report\RecordReportController;
use App\Models\ActivitySchedule;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\ProgramSection;
use App\Models\Semester;
use App\Models\User;
use App\Support\Sections;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\StudentSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sections: a program divided into sections (program.has_sections) has sections per year level (program_sections);
 * each semester's enrollment of a student can be in one (enrollments.program_section_id), and an activity, or one of
 * its days, can be for some sections only. StudentSeeder's BSN has sections A and B in every year level.
 */

beforeEach(function () {
    $this->withoutVite();
    // (tests start empty: the 100 students, with BSN's sections)
    $this->seed([DatabaseSeeder::class, StudentSeeder::class]);
    Storage::fake('local');
    $this->travelTo('2026-12-08 09:00');

    $this->admin = User::where('email', 'admin@campustrack.test')->firstOrFail();
    $this->organizer = User::where('email', 'organizer@campustrack.test')->firstOrFail();
    $this->bsn = Program::where('abbreviation', 'BSN')->firstOrFail();
    $this->section = fn (int $level, string $name) => ProgramSection::where('program_id', $this->bsn->id)->where('year_level', $level)->where('name', $name)->firstOrFail();
    // a BSN 1st Year student of a section this semester
    $this->studentOf = fn (ProgramSection $section) => User::query()->withRole('Student')->whereHas('currentEnrollment', fn ($enrollment) => $enrollment->where('program_section_id', $section->id))->firstOrFail();
    $this->activity = fn (string $title, array $audience, array $dates = ['2026-12-15']) => $this->actingAs($this->organizer)->post(route('activities.store'), [
        'title' => $title,
        'schedule' => array_map(fn ($date) => ['date' => $date, 'start_time' => '09:00', 'end_time' => '11:00'], $dates),
        ...campusPin(),
        ...$audience,
    ]);
});

it('lets an administrator divide a program into sections, and keeps a section that students use', function () {
    $bsit = Program::where('abbreviation', 'BSIT')->firstOrFail();
    expect($bsit->has_sections)->toBeFalse();

    // a year level cannot have the same name twice, and sectioning needs some sections
    $this->actingAs($this->admin)->putJson(route('programs.update', $bsit), ['program_name' => $bsit->program_name, 'abbreviation' => 'BSIT', 'has_sections' => true, 'sections' => []])
        ->assertUnprocessable()->assertJsonValidationErrors('sections');
    $this->actingAs($this->admin)->putJson(route('programs.update', $bsit), [
        'program_name' => $bsit->program_name, 'abbreviation' => 'BSIT', 'has_sections' => true,
        'sections' => [['year_level' => 1, 'name' => 'a'], ['year_level' => 1, 'name' => 'A']],
    ])->assertUnprocessable()->assertJsonValidationErrors('sections');

    $this->actingAs($this->admin)->putJson(route('programs.update', $bsit), [
        'program_name' => $bsit->program_name, 'abbreviation' => 'BSIT', 'has_sections' => true,
        'sections' => [['year_level' => 1, 'name' => 'a'], ['year_level' => 1, 'name' => 'B'], ['year_level' => 2, 'name' => 'A']],
    ])->assertOk();
    expect($bsit->fresh()->has_sections)->toBeTrue()
        ->and($bsit->sections()->get()->map->code()->all())->toBe(['1-A', '1-B', '2-A']);

    // its page shows them, with how many students each has
    $this->actingAs($this->admin)->get(route('programs.show', $this->bsn))
        ->assertInertia(fn (Assert $page) => $page->has('sections', 8)->where('sections.0.name', 'A')->where('sections.0.count', fn ($count) => $count > 0));

    // a section with students is kept; an unused one can go
    $used = ($this->section)(1, 'A');
    $keep = $this->bsn->sections()->whereKeyNot([$used->id, ($this->section)(4, 'B')->id])->get()->map(fn ($section) => ['id' => $section->id, 'year_level' => $section->year_level, 'name' => $section->name])->all();
    $this->actingAs($this->admin)->putJson(route('programs.update', $this->bsn), ['program_name' => $this->bsn->program_name, 'abbreviation' => 'BSN', 'has_sections' => true, 'sections' => $keep])
        ->assertUnprocessable()->assertJsonValidationErrors(['sections' => 'Section 1-A has students or activities, so it cannot be removed: archive it instead.']);
    expect(ProgramSection::whereKey($used->id)->exists())->toBeTrue();

    // turned off, the sections stay with the students who have them
    $this->actingAs($this->admin)->putJson(route('programs.update', $this->bsn), ['program_name' => $this->bsn->program_name, 'abbreviation' => 'BSN', 'has_sections' => false])->assertOk();
    expect($this->bsn->fresh()->has_sections)->toBeFalse()->and($this->bsn->sections()->count())->toBe(8);
});

it('puts a student in a section with Add Enrollment, not on the account form, and drops it when they move up', function () {
    $a = ($this->section)(1, 'A');
    $b = ($this->section)(1, 'B');
    $student = ($this->studentOf)($a);
    $enroll = fn (array $values) => $this->actingAs($this->admin)->post(route('admin.users.enrollments.store', $student), [
        'semester_id' => Semester::current()->id, 'program_id' => $this->bsn->id, 'year_level' => 1, ...$values,
    ]);

    // the account form of a student already does not change their program, year level or section
    $this->actingAs($this->admin)->put(route('admin.users.update', $student), ['email' => $student->email, 'role' => 'Student', 'program_id' => $this->bsn->id, 'year_level' => 1, 'section_id' => $b->id])
        ->assertSessionHasNoErrors();
    expect($student->fresh()->currentEnrollment->program_section_id)->toBe($a->id);

    // not a section of their year level
    $enroll(['section_id' => ($this->section)(2, 'A')->id])->assertSessionHasErrors(['section_id' => 'Choose a section of this program and year level (not an archived one).']);

    $enroll(['section_id' => $b->id])->assertSessionHasNoErrors();
    expect($student->fresh()->currentEnrollment->program_section_id)->toBe($b->id)
        ->and($student->fresh()->currentEnrollment->status)->toBe('enrolled');

    // their pages show it
    $this->actingAs($this->admin)->get(route('admin.users.edit', $student))
        ->assertInertia(fn (Assert $page) => $page->where('user.section_id', $b->id)->where('user.section', 'B'));

    // moved up to the 2nd Year (no section chosen): none
    $enroll(['year_level' => 2])->assertSessionHasNoErrors();
    expect($student->fresh()->currentEnrollment->program_section_id)->toBeNull();
});

it('limits an activity to sections: only their students can attend it', function () {
    $a = ($this->section)(1, 'A');
    $b = ($this->section)(1, 'B');
    [$inA, $inB] = [($this->studentOf)($a), ($this->studentOf)($b)];
    $secondYear = ($this->studentOf)(($this->section)(2, 'B'));

    // BSN 1-A, and (no sections chosen) every 2nd Year; a section of another year level chosen is left out
    ($this->activity)('Section A Orientation', ['program_scope' => 'specific', 'program_ids' => [$this->bsn->id], 'year_levels' => [1, 2], 'section_ids' => [$a->id, ($this->section)(3, 'A')->id]])
        ->assertSessionHasNoErrors();
    $activity = ActivitySchedule::whereRelation('series', 'title', 'Section A Orientation')->firstOrFail();

    expect($activity->sections->pluck('id')->all())->toBe([$a->id])
        ->and($activity->isEligibleFor($inA->fresh()))->toBeTrue()
        ->and($activity->isEligibleFor($inB->fresh()))->toBeFalse()
        ->and($activity->isEligibleFor($secondYear->fresh()))->toBeTrue()
        ->and($activity->audienceLabel())->toBe('BSN · 1st Year, 2nd Year · Sections BSN 1-A');

    // the students' own lists (ActivitySchedule::availableTo) agree
    // (as students who set up their account)
    $listed = fn (User $student) => collect($this->actingAs(tap($student, fn (User $user) => $user->forceFill(['already_updated_profile' => true, 'already_updated_password' => true])->save()))
        ->get(route('student.activities.index'))->viewData('page')['props']['activities'])->pluck('title');
    expect($listed($inA))->toContain('Section A Orientation')
        ->and($listed($inB))->not->toContain('Section A Orientation');

    // the activity's page and form show the sections
    $this->actingAs($this->organizer)->get(route('activities.edit', $activity))
        ->assertInertia(fn (Assert $page) => $page->where('activity.section_ids', [$a->id])->where('activity.sections_label', 'BSN 1-A')
            ->where('programs', fn ($programs) => collect($programs)->firstWhere('abbreviation', 'BSN')['has_sections'] && count(collect($programs)->firstWhere('abbreviation', 'BSN')['sections']) === 8));
});

it('lets activities for different sections share a day, and gives each time slot its own sections', function () {
    $a = ($this->section)(1, 'A');
    $b = ($this->section)(1, 'B');
    $firstYear = ['program_scope' => 'specific', 'program_ids' => [$this->bsn->id], 'year_levels' => [1]];

    ($this->activity)('Section A Seminar', [...$firstYear, 'section_ids' => [$a->id]], ['2027-01-12'])->assertSessionHasNoErrors();
    // section B that day: free; section A again, or the whole 1st Year: taken
    ($this->activity)('Section B Seminar', [...$firstYear, 'section_ids' => [$b->id]], ['2027-01-12'])->assertSessionHasNoErrors();
    ($this->activity)('Section A Again', [...$firstYear, 'section_ids' => [$a->id]], ['2027-01-12'])->assertSessionHasErrors('schedule');
    ($this->activity)('Whole 1st Year', $firstYear, ['2027-01-12'])->assertSessionHasErrors('schedule');

    // one date, two time slots at the same time: one for A, one for B
    $slot = fn (int $session, ProgramSection $section) => ['date' => '2027-01-19', 'session' => $session, 'start_time' => '09:00', 'end_time' => '11:00', ...$firstYear, 'section_ids' => [$section->id]];
    $this->actingAs($this->organizer)->post(route('activities.store'), [
        'title' => 'Lab Batches', 'separate_audiences' => 1, 'schedule' => [$slot(1, $a), $slot(2, $b)], ...campusPin(),
    ])->assertSessionHasNoErrors();
    $activity = ActivitySchedule::whereRelation('series', 'title', 'Lab Batches')->firstOrFail();
    [$one, $two] = $activity->days()->all();

    expect($one->sections->pluck('id')->all())->toBe([$a->id])
        ->and($two->sections->pluck('id')->all())->toBe([$b->id])
        ->and($activity->isEligibleOn(($this->studentOf)($a)->fresh(), $one))->toBeTrue()
        ->and($activity->isEligibleOn(($this->studentOf)($a)->fresh(), $two))->toBeFalse();

    // the same section in both: they share students
    $this->actingAs($this->organizer)->post(route('activities.store'), [
        'title' => 'Clashing Batches', 'separate_audiences' => 1, 'schedule' => [$slot(1, $a), [...$slot(2, $b), 'section_ids' => [$a->id], 'date' => '2027-01-26'], [...$slot(3, $a), 'date' => '2027-01-26']], ...campusPin(),
    ])->assertSessionHasErrors('schedule');
});

it('sets sections from the bulk update and the import', function () {
    $this->travelTo('2026-10-01 09:00');
    $a = ($this->section)(1, 'A');
    $student = ($this->studentOf)($a);

    // bulk update: a named section; an unknown one or one of a program without sections is refused
    $csv = "ID Number,Program,Year Level,Section\n{$student->id_number},BSN,1,B\n";
    $location = $this->actingAs($this->admin)->post(route('admin.users.bulk-update'), ['bulk_file' => UploadedFile::fake()->createWithContent('s.csv', $csv), 'guidelines_accepted' => 1])->headers->get('Location');
    $this->actingAs($this->admin)->get($location)->assertInertia(fn (Assert $page) => $page->where('rows.0.status', 'ready')->where('rows.0.current_section', 'A')->where('rows.0.section', 'B'));

    $bad = "ID Number,Program,Year Level,Section\n{$student->id_number},BSN,1,Z\n";
    $location = $this->actingAs($this->admin)->post(route('admin.users.bulk-update'), ['bulk_file' => UploadedFile::fake()->createWithContent('b.csv', $bad), 'guidelines_accepted' => 1])->headers->get('Location');
    $this->actingAs($this->admin)->get($location)->assertInertia(fn (Assert $page) => $page->where('rows.0.status', 'invalid')->where('rows.0.errors.0', 'BSN 1st Year has no section "Z".'));

    // the import: with a Section column, and the old eight columns still work
    $import = "ID Number,Firstname,Middlename,Lastname,Suffix,email,Program,Year Level,Section\n"
        ."2026-00201,Ana,,Lim,,ana@example.com,BSN,1,B\n"
        ."2026-00202,Ben,,Tan,,ben@example.com,BSIT,1,A\n";
    $response = $this->actingAs($this->admin)->post(route('admin.users.import'), ['import_file' => UploadedFile::fake()->createWithContent('u.csv', $import), 'guidelines_accepted' => true]);
    $token = Str::afterLast($response->headers->get('Location'), '/');
    $this->actingAs($this->admin)->get(route('admin.users.import.preview', $token))
        ->assertInertia(fn (Assert $page) => $page->where('rows.0.status', 'ready')->where('rows.0.section', 'B')
            ->where('rows.1.status', 'invalid')->where('rows.1.reason', 'BSIT is not divided into sections: leave the section empty.'));
    $this->actingAs($this->admin)->post(route('admin.users.import.commit', $token), ['rows' => [2]]);
    expect(User::where('email', 'ana@example.com')->firstOrFail()->currentEnrollment->program_section_id)->toBe(($this->section)(1, 'B')->id);

    $old = "ID Number,Firstname,Middlename,Lastname,Suffix,email,Program,Year Level\n2026-00203,Cy,,Go,,cy@example.com,BSN,2\n";
    $response = $this->actingAs($this->admin)->post(route('admin.users.import'), ['import_file' => UploadedFile::fake()->createWithContent('o.csv', $old), 'guidelines_accepted' => true]);
    $token = Str::afterLast($response->headers->get('Location'), '/');
    $this->actingAs($this->admin)->get(route('admin.users.import.preview', $token))->assertInertia(fn (Assert $page) => $page->where('rows.0.status', 'ready')->where('rows.0.section', ''));
    expect(Enrollment::count())->toBeGreaterThan(0);
});

it('breaks the analytics down by section, and puts a section in the templates', function () {
    ($this->activity)('First Year Assembly', ['program_scope' => 'specific', 'program_ids' => [$this->bsn->id], 'year_levels' => [1]])->assertSessionHasNoErrors();
    $activity = ActivitySchedule::whereRelation('series', 'title', 'First Year Assembly')->firstOrFail();

    // the activity's analytics: each section of its students
    $this->actingAs($this->organizer)->get(route('activities.analytics', $activity))
        ->assertInertia(fn (Assert $page) => $page->where('sectionBreakdown.0.section', 'BSN 1-A')->where('sectionBreakdown.1.section', 'BSN 1-B')->has('sectionBreakdown', 2));

    // the organizer's analytics: BSN's sections, one chart group each
    $this->actingAs($this->organizer)->get(route('organizer.analytics'))
        ->assertInertia(fn (Assert $page) => $page->where('programSectionRolling.0.program', 'BSN')->where('programSectionRolling.0.groups.0.label', '1-A'));

    // the templates' first row: a BSN section
    $csv = $this->actingAs($this->admin)->get(route('admin.users.bulk-update.template', 'csv'))->streamedContent();
    expect(str_getcsv(explode("\n", trim($csv))[1]))->toBe(['2026-10001', 'BSN', '1', 'A']);
    $csv = $this->actingAs($this->admin)->get(route('admin.users.import-template', 'csv'))->streamedContent();
    expect(array_slice(str_getcsv(explode("\n", trim($csv))[1]), -3))->toBe(['BSN', '1', 'A']);
});

it('archives a section that has students instead of removing it', function () {
    $a = ($this->section)(1, 'A');
    $b = ($this->section)(1, 'B');
    $student = ($this->studentOf)($a);

    // the form knows which sections are in use (BSN 1-A has students)
    $this->actingAs($this->admin)->get(route('programs.edit', $this->bsn))
        ->assertInertia(fn (Assert $page) => $page->where('program.sections.0.name', 'A')->where('program.sections.0.in_use', true)->where('program.sections.0.archived', false));

    // archived: kept, and its students keep it
    $rows = fn (array $archived) => $this->bsn->sections()->get()->map(fn ($section) => ['id' => $section->id, 'year_level' => $section->year_level, 'name' => $section->name, 'archived' => in_array($section->id, $archived, true)])->all();
    $this->actingAs($this->admin)->putJson(route('programs.update', $this->bsn), ['program_name' => $this->bsn->program_name, 'abbreviation' => 'BSN', 'has_sections' => true, 'sections' => $rows([$a->id])])->assertOk();
    expect($a->fresh()->archived_at)->not->toBeNull()
        ->and($student->fresh()->currentEnrollment->program_section_id)->toBe($a->id);

    // not given to anyone new: not with Add Enrollment, nor in a file
    $other = ($this->studentOf)($b);
    $this->actingAs($this->admin)->post(route('admin.users.enrollments.store', $other), [
        'semester_id' => Semester::current()->id, 'program_id' => $this->bsn->id, 'year_level' => 1, 'section_id' => $a->id,
    ])->assertSessionHasErrors('section_id');
    expect(Sections::named($this->bsn->id, 1, 'A')['error'])->toBe('Section A of BSN 1st Year is archived.');

    // restored
    $this->actingAs($this->admin)->putJson(route('programs.update', $this->bsn), ['program_name' => $this->bsn->program_name, 'abbreviation' => 'BSN', 'has_sections' => true, 'sections' => $rows([])])->assertOk();
    expect($a->fresh()->archived_at)->toBeNull();
});

it('narrows a student list to a section of the program shown', function () {
    $a = ($this->section)(1, 'A');
    $head = User::where('email', 'programhead@campustrack.test')->firstOrFail();
    $head->headedPrograms()->sync([$this->bsn->id]);
    $head->forceFill(['already_updated_profile' => true, 'already_updated_password' => true])->save();
    $inA = Enrollment::where('program_section_id', $a->id)->where('semester_id', Semester::current()->id)->pluck('user_id')->sort()->values()->all();

    // their only program is divided into sections: the dropdown lists the 1st Year's, and one narrows the list
    $this->actingAs($head)->get(route('program-head.students', ['year_level' => 1, 'section' => $a->id]))
        ->assertInertia(fn (Assert $page) => $page->where('sections.0.label', 'Section A')->where('selectedSection', $a->id)
            ->where('students', fn ($students) => collect($students)->pluck('id')->sort()->values()->all() === $inA));

    // a section of another year level is not kept
    $this->actingAs($head)->get(route('program-head.students', ['year_level' => 2, 'section' => $a->id]))
        ->assertInertia(fn (Assert $page) => $page->where('selectedSection', null)->where('sections.0.label', 'Section A'));
});

it('breaks an activity report down by section, and names the section of each student', function () {
    ($this->activity)('Second Year Assembly', ['program_scope' => 'specific', 'program_ids' => [$this->bsn->id], 'year_levels' => [2]])->assertSessionHasNoErrors();
    $activity = ActivitySchedule::whereRelation('series', 'title', 'Second Year Assembly')->firstOrFail();

    [, $data] = app(RecordReportController::class)->buildActivity($this->organizer, $activity);

    expect($data['bySection']->pluck('section')->all())->toBe(['BSN 2-A', 'BSN 2-B'])
        ->and($data['bySection']->sum('students'))->toBe($data['totals']['students'])
        ->and(collect($data['sections'])->unique()->sort()->values()->all())->toBe(['BSN 2-A', 'BSN 2-B']);
});
