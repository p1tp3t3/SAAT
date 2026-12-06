<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use Throwable;

/**
 * Bulk update of students' program and year level from a CSV / Excel file (Users > Bulk Update), like the user
 * import: read and check every row first (nothing saved), the administrator reviews them, then the chosen rows are
 * saved as each student's enrollment in the current semester (EnrollmentService).
 *
 * The file: ID Number, Program (its abbreviation, e.g. BSIT), Year Level (1-4, or "1st Year" ...).
 */
class StudentBulkUpdateService
{
    public const HEADERS = ['ID Number', 'Program', 'Year Level'];

    public function __construct(private EnrollmentService $enrollments) {}

    /**
     * The rows of the file, checked: [{ row, id_number, program, year_level, user_id, name, current_program,
     * current_year_level, status (ready | unchanged | invalid), errors: [...] }].
     *
     * @throws InvalidArgumentException when the file cannot be read or its header row is wrong
     */
    public function preview(UploadedFile $file): array
    {
        return $this->check($this->readRows($file));
    }

    /**
     * The chosen rows (by row number), checked again now: the ones still ready to save, and how many are skipped
     * (they changed since the review). Returns ['update' => [rows], 'skipped' => n].
     */
    public function plan(array $rows, array $rowNumbers): array
    {
        $chosen = array_flip(array_map('intval', $rowNumbers));
        $checked = $this->check(array_map(fn (array $row) => ['row' => $row['row'], 'id_number' => $row['id_number'], 'program' => $row['program'], 'year_level' => $row['year_level']], $rows));
        $update = [];
        $skipped = 0;

        foreach ($checked as $row) {
            if (! isset($chosen[$row['row']])) {
                continue;
            }
            if ($row['status'] !== 'ready') {
                $skipped++;

                continue;
            }

            $update[] = collect($row)->only(['row', 'id_number', 'name', 'user_id', 'program', 'program_id', 'year_level'])->all();
        }

        return ['update' => $update, 'skipped' => $skipped];
    }

    /**
     * Saves one student's row (from plan()) as their enrollment in the current semester (UpdateStudentEnrollmentJob).
     * Returns null when saved, else the failure: ['row', 'id_number', 'name', 'error'].
     */
    public function updateStudent(array $row): ?array
    {
        $fail = fn (string $error) => ['row' => $row['row'] ?? null, 'id_number' => $row['id_number'] ?? null, 'name' => $row['name'] ?? null, 'error' => $error];

        $student = User::query()->find($row['user_id'] ?? null);
        if (! $student || ! $student->hasRole('Participant')) {
            return $fail('This account no longer exists or is not a student.');
        }
        if (! Program::query()->notArchived()->whereKey($row['program_id'] ?? null)->exists()) {
            return $fail("The program {$row['program']} no longer exists or was archived.");
        }

        try {
            if (! $this->enrollments->enrollCurrent($student, (int) $row['program_id'], (int) $row['year_level'])) {
                return $fail('There is no current semester to update the student in.');
            }
        } catch (Throwable $exception) {
            Log::warning('Student bulk update failed for one student.', ['user_id' => $student->id, 'exception' => $exception->getMessage()]);

            return $fail('It could not be saved.');
        }

        return null;
    }

    /**
     * Saves the chosen rows at once (without the queue). Returns ['updated' => n, 'skipped' => n, 'failed' => n].
     */
    public function apply(array $rows, array $rowNumbers): array
    {
        $plan = $this->plan($rows, $rowNumbers);
        $failed = 0;

        DB::transaction(function () use ($plan, &$failed) {
            foreach ($plan['update'] as $row) {
                $failed += $this->updateStudent($row) ? 1 : 0;
            }
        });

        return ['updated' => count($plan['update']) - $failed, 'skipped' => $plan['skipped'], 'failed' => $failed];
    }

    /** Gives every row its student, the change, and a status with the reasons. */
    private function check(array $rows): array
    {
        $programs = Program::query()->notArchived()->get(['id', 'abbreviation'])->keyBy(fn (Program $program) => strtoupper($program->abbreviation));
        $idNumbers = array_values(array_filter(array_map(fn (array $row) => trim((string) $row['id_number']), $rows)));
        $students = User::query()
            ->with(['currentEnrollment', 'program', 'roles'])
            ->whereIn('id_number', $idNumbers)
            ->get()
            ->keyBy(fn (User $user) => strtolower((string) $user->id_number));
        $counts = array_count_values(array_map('strtolower', $idNumbers));

        return array_map(function (array $row) use ($programs, $students, $counts) {
            $idNumber = trim((string) $row['id_number']);
            $code = strtoupper(trim((string) $row['program']));
            $yearLevel = UserImportService::yearLevel($row['year_level']);
            $student = $idNumber === '' ? null : $students->get(strtolower($idNumber));
            $program = $programs->get($code);
            $errors = [];

            if ($idNumber === '') {
                $errors[] = 'The ID number is missing.';
            } elseif (($counts[strtolower($idNumber)] ?? 0) > 1) {
                $errors[] = 'This ID number is in the file more than once.';
            } elseif (! $student) {
                $errors[] = 'No account has this ID number.';
            } elseif (! $student->hasRole('Participant')) {
                $errors[] = 'This account is not a student (participant).';
            }
            if ($code === '') {
                $errors[] = 'The program is missing.';
            } elseif (! $program) {
                $errors[] = "There is no program \"{$code}\" (use its abbreviation, e.g. BSIT).";
            }
            if (! is_int($yearLevel) || ! array_key_exists($yearLevel, Enrollment::YEAR_LEVELS)) {
                $errors[] = 'The year level must be 1, 2, 3 or 4.';
            }

            $currentProgram = $student?->currentEnrollment?->program_id ?? $student?->program_id;
            $currentYear = $student?->currentEnrollment?->year_level;
            $status = match (true) {
                $errors !== [] => 'invalid',
                (int) $currentProgram === (int) $program->id && (int) $currentYear === $yearLevel => 'unchanged',
                default => 'ready',
            };

            return [
                'row' => $row['row'],
                'id_number' => $idNumber,
                'program' => $code,
                'year_level' => $yearLevel,
                'program_id' => $program?->id,
                'user_id' => $student?->id,
                'name' => $student?->name,
                'current_program' => $currentProgram ? Program::find($currentProgram)?->abbreviation : null,
                'current_year_level' => $currentYear,
                'status' => $status,
                'errors' => $errors,
            ];
        }, $rows);
    }

    /** The rows of the first sheet under the header row (empty rows left out). */
    private function readRows(UploadedFile $file): array
    {
        try {
            $reader = IOFactory::createReaderForFile($file->getRealPath());
            $reader->setReadDataOnly(true);

            $sheets = $reader->listWorksheetInfo($file->getRealPath());
            if ($sheets === []) {
                throw new InvalidArgumentException('The uploaded file does not contain a worksheet.');
            }

            $reader->setLoadSheetsOnly($sheets[0]['worksheetName']);
            $reader->setReadFilter(new class implements IReadFilter
            {
                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return in_array($columnAddress, ['A', 'B', 'C'], true);
                }
            });

            $spreadsheet = $reader->load($file->getRealPath());
            $worksheet = $spreadsheet->getActiveSheet();
            $headers = array_map(fn ($header) => ltrim(trim((string) $header), "\xEF\xBB\xBF"), $worksheet->rangeToArray('A1:C1', null, true, false)[0] ?? []);

            if (array_map('strtolower', $headers) !== array_map('strtolower', self::HEADERS)) {
                throw new InvalidArgumentException('The header row must be exactly: '.implode(', ', self::HEADERS).'.');
            }

            $rows = [];
            for ($number = 2; $number <= $worksheet->getHighestDataRow(); $number++) {
                $values = array_pad($worksheet->rangeToArray("A{$number}:C{$number}", null, true, false)[0] ?? [], 3, null);
                if (count(array_filter($values, fn ($value) => trim((string) $value) !== '')) === 0) {
                    continue;
                }
                $rows[] = ['row' => $number, 'id_number' => (string) ($values[0] ?? ''), 'program' => (string) ($values[1] ?? ''), 'year_level' => (string) ($values[2] ?? '')];
            }

            $spreadsheet->disconnectWorksheets();

            if ($rows === []) {
                throw new InvalidArgumentException('The file has no rows under the header.');
            }

            return $rows;
        } catch (InvalidArgumentException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::warning('Student bulk update could not read the uploaded spreadsheet.', ['exception' => $exception::class]);

            throw new InvalidArgumentException('The file could not be read. Use the CSV or Excel template.');
        }
    }

    /** Whether there is a current semester to save the enrollments in. */
    public static function hasCurrentSemester(): bool
    {
        return Semester::current() !== null;
    }
}
