<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Admin\StudentBulkUpdateRequest;
use App\Models\Program;
use App\Services\StudentBulkUpdateService;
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
 * like the user import: upload, review every row, then save the chosen ones (StudentBulkUpdateService).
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

    /** Step 3: saves the chosen rows (checked again) and goes back to the users. */
    public function commit(Request $request, string $token): RedirectResponse
    {
        $pending = $this->pending($request, $token);
        $chosen = $request->validate(['rows' => ['required', 'array', 'min:1'], 'rows.*' => ['integer']], ['rows.required' => 'Choose at least one row to update.'])['rows'];

        $result = $this->service->apply($pending['rows'], $chosen);
        Cache::forget(self::CACHE_PREFIX.$token);

        $message = "{$result['updated']} student".($result['updated'] === 1 ? '' : 's').' updated (program and year level in the current semester).';
        if ($result['skipped']) {
            $message .= " {$result['skipped']} skipped: they changed since the review.";
        }

        return redirect()->route('admin.users.index')->with('success', $message);
    }

    public function cancel(Request $request, string $token): RedirectResponse
    {
        $this->pending($request, $token);
        Cache::forget(self::CACHE_PREFIX.$token);

        return redirect()->route('admin.users.index')->with('info', 'Bulk update cancelled. No students were changed.');
    }

    /** The template: the header row and three example rows. */
    public function template(string $format)
    {
        abort_unless(in_array($format, ['csv', 'xlsx'], true), 404);

        $programs = Program::notArchived()->orderBy('abbreviation')->pluck('abbreviation')->all();
        $program = fn (int $index) => $programs[$index % max(1, count($programs))] ?? 'BSIT';
        $rows = [StudentBulkUpdateService::HEADERS, ['2026-10001', $program(0), 2], ['2026-10002', $program(1), 3], ['2026-10003', $program(2), 4]];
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
        abort_unless(is_array($pending) && (int) $pending['user_id'] === (int) $request->user()->id, 404, 'This bulk update has expired or was already saved. Upload the file again.');

        return $pending;
    }
}
