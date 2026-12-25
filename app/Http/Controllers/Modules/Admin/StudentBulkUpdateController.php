<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Admin\StudentBulkUpdateRequest;
use App\Models\Program;
use App\Models\ProgramSection;
use App\Services\StudentBulkUpdateService;
use App\Support\StudentBulkUpdateBatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Users > Bulk Update: students' program and year level from a CSV / Excel file (ID Number, Program, Year Level),
 * like the user import: upload, review every row, then save the chosen ones on the queue, one job per student
 * (StudentBulkUpdateService, StudentBulkUpdateBatch).
 */
class StudentBulkUpdateController extends Controller
{
    private const CACHE_PREFIX = 'student-bulk-update:';

    private const TTL_MINUTES = 30;

    public function __construct(private StudentBulkUpdateService $service) {}

    /** Step 1: read and check the file, then show every row for review. Nothing is saved yet. */
    public function upload(StudentBulkUpdateRequest $request): RedirectResponse
    {
        if (! StudentBulkUpdateService::hasCurrentSemester()) {
            return back()->withErrors(['bulk_file' => 'There is no current semester to update the students in. Set up the school year first.']);
        }

        try {
            $rows = $this->service->preview($request->file('bulk_file'));
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['bulk_file' => $exception->getMessage()]);
        }

        $token = Str::random(40);
        Cache::put(self::CACHE_PREFIX.$token, [
            'user_id' => $request->user()->id,
            'file_name' => $request->file('bulk_file')->getClientOriginalName(),
            'rows' => $rows,
        ], now()->addMinutes(self::TTL_MINUTES));

        return redirect()->route('admin.users.bulk-update.preview', $token);
    }

    /** Step 2: the rows, each with its student, the change and its status. */
    public function preview(Request $request, string $token): Response
    {
        $pending = $this->pending($request, $token);
        $rows = collect($pending['rows']);

        return Inertia::render('Admin/Users/BulkUpdatePreview', [
            'token' => $token,
            'fileName' => $pending['file_name'],
            'rows' => $rows->map(fn (array $row) => collect($row)->except(['program_id', 'user_id'])->all())->values(),
            'counts' => [
                'total' => $rows->count(),
                'ready' => $rows->where('status', 'ready')->count(),
                'unchanged' => $rows->where('status', 'unchanged')->count(),
                'invalid' => $rows->where('status', 'invalid')->count(),
            ],
            'expiresInMinutes' => self::TTL_MINUTES,
        ]);
    }

    /**
     * Step 3: the chosen rows (checked again) go on the queue, one UpdateStudentEnrollmentJob per student in a job
     * batch, and the progress page follows it.
     */
    public function commit(Request $request, string $token): RedirectResponse
    {
        $pending = $this->pending($request, $token);
        $chosen = $request->validate(['rows' => ['required', 'array', 'min:1'], 'rows.*' => ['integer']], ['rows.required' => 'Choose at least one row to update.'])['rows'];

        $plan = $this->service->plan($pending['rows'], $chosen);
        Cache::forget(self::CACHE_PREFIX.$token);

        if ($plan['update'] === []) {
            return redirect()->route('admin.users.index')->with('info', $this->summary(['updated' => 0, 'skipped' => $plan['skipped'], 'failed' => 0, 'failures' => [], 'not_run' => 0]));
        }

        $batch = StudentBulkUpdateBatch::start($request->user(), $plan);

        return redirect()->route('admin.users.bulk-update.progress', $batch->id);
    }

    /** Progress of a queued bulk update (the page reloads this every second while the batch runs). */
    public function progress(Request $request, string $batch): Response
    {
        $found = StudentBulkUpdateBatch::find($batch, $request->user());
        abort_unless($found, 404, 'This update has finished or does not exist.');

        return Inertia::render('Admin/Users/BulkUpdateProgress', ['batch' => StudentBulkUpdateBatch::status($found)]);
    }

    /** Stops a queued bulk update: students already updated stay updated, the rest are left as they are. */
    public function stop(Request $request, string $batch): RedirectResponse
    {
        $found = StudentBulkUpdateBatch::find($batch, $request->user());
        abort_unless($found, 404);

        if (! $found->finished()) {
            $found->cancel();
        }

        return back()->with('info', 'Update stopped. Students already updated were kept.');
    }

    /** When the batch is done (or stopped): the summary on the users page. */
    public function finish(Request $request, string $batch): RedirectResponse
    {
        $found = StudentBulkUpdateBatch::find($batch, $request->user());
        abort_unless($found, 404, 'This update has finished or does not exist.');

        if (! $found->finished() && ! $found->cancelled()) {
            return redirect()->route('admin.users.bulk-update.progress', $found->id);
        }

        $result = StudentBulkUpdateBatch::result($found);

        return redirect()->route('admin.users.index')->with($result['failed'] ? 'error' : 'success', $this->summary($result));
    }

    private function summary(array $result): string
    {
        $message = "{$result['updated']} student".($result['updated'] === 1 ? '' : 's').' updated (program and year level in the current semester).';
        if ($result['skipped']) {
            $message .= " {$result['skipped']} skipped: they changed since the review.";
        }
        if ($result['failed']) {
            $listed = collect($result['failures'])->take(5)->map(fn (array $failure) => ($failure['id_number'] ?? 'Row '.$failure['row']).': '.$failure['error'])->implode('; ');
            $message .= " {$result['failed']} could not be updated ({$listed}".($result['failed'] > 5 ? '; ...' : '').').';
        }
        if ($result['not_run']) {
            $message .= " {$result['not_run']} left as they were (stopped).";
        }

        return $message;
    }

    public function cancel(Request $request, string $token): RedirectResponse
    {
        $this->pending($request, $token);
        Cache::forget(self::CACHE_PREFIX.$token);

        return redirect()->route('admin.users.index')->with('info', 'Update cancelled. No students were changed.');
    }

    /** The template: the header row and three example rows. */
    public function template(string $format)
    {
        abort_unless(in_array($format, ['csv', 'xlsx'], true), 404);

        $programs = Program::notArchived()->orderBy('abbreviation')->pluck('abbreviation')->all();
        $program = fn (int $index) => $programs[$index % max(1, count($programs))] ?? 'BSIT';
        // (Section: only for a program divided into sections; empty keeps the student's section when it still fits)
        // the first row: a program divided into sections and one of its sections, when there is one
        $sectioned = ProgramSection::query()->whereHas('program', fn ($query) => $query->notArchived()->where('has_sections', true))
            ->with('program')->orderBy('year_level')->orderBy('name')->first();
        $rows = [[...StudentBulkUpdateService::HEADERS, StudentBulkUpdateService::SECTION_HEADER], $sectioned ? ['2026-10001', $sectioned->program->abbreviation, $sectioned->year_level, $sectioned->name] : ['2026-10001', $program(0), 2, ''], ['2026-10002', $program(1), 3, ''], ['2026-10003', $program(2), 4, '']];
        $filename = 'saat-student-bulk-update-template.'.$format;

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($rows): void {
                $output = fopen('php://output', 'w');
                foreach ($rows as $row) {
                    fputcsv($output, $row);
                }
                fclose($output);
            }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows);

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** The upload of this token, only for the administrator who made it. */
    private function pending(Request $request, string $token): array
    {
        $pending = Cache::get(self::CACHE_PREFIX.$token);
        abort_unless(is_array($pending) && (int) $pending['user_id'] === (int) $request->user()->id, 404, 'This update has expired or was already saved. Upload the file again.');

        return $pending;
    }
}
