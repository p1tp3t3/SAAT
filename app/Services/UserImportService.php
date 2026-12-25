<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Role;
use App\Models\User;
use App\Support\Sections;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use Throwable;

class UserImportService
{
    /**
     * The file's header row: the student's ID number, the name in parts (middle name and suffix may be left blank),
     * then each user's own program (its abbreviation) and year level (1-4).
     */
    public const HEADERS = ['ID Number', 'Firstname', 'Middlename', 'Lastname', 'Suffix', 'email', 'Program', 'Year Level'];

    /** An optional last column: the student's section, for a program divided into sections (empty: none). */
    public const SECTION_HEADER = 'Section';

    /** The spreadsheet columns read (one per header: A to H, and I for the section). */
    private const COLUMNS = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I'];

    /**
     * Step 1: read the file and check every row without saving anything.
     * Each row comes back with a status: ready, invalid or duplicate (and the reasons).
     *
     * @return array<int, array{row: int, id_number: string, first_name: string, middle_name: string, last_name: string, suffix: string, email: string, program: string, program_id: ?int, year_level: int|string, status: string, reason: ?string}>
     */
    public function preview(UploadedFile $file): array
    {
        return $this->check(array_map(fn (array $row): array => [
            'row' => $row['row'],
            'id_number' => $row['ID Number'],
            'first_name' => $row['Firstname'],
            'middle_name' => $row['Middlename'],
            'last_name' => $row['Lastname'],
            'suffix' => $row['Suffix'],
            'email' => $row['email'],
            'program' => $row['Program'],
            'year_level' => $row['Year Level'],
            'section' => $row[self::SECTION_HEADER] ?? '',
        ], $this->readRows($file)));
    }

    /**
     * Change one previewed row (fixed during review) and check every row again,
     * since an edited email or ID number can create or clear a duplicate elsewhere in the file.
     *
     * @param  array{id_number: string, first_name: string, middle_name: ?string, last_name: string, suffix: ?string, email: string, program: string, year_level: int|string}  $values
     */
    public function updateRow(array $previewRows, int $rowNumber, array $values): array
    {
        return $this->check(array_map(fn (array $row): array => (int) $row['row'] === $rowNumber
            ? [
                'row' => $row['row'],
                'id_number' => $values['id_number'],
                'first_name' => $values['first_name'],
                'middle_name' => $values['middle_name'] ?? '',
                'last_name' => $values['last_name'],
                'suffix' => $values['suffix'] ?? '',
                'email' => $values['email'],
                'program' => $values['program'],
                'year_level' => $values['year_level'],
                'section' => $values['section'] ?? '',
            ]
            : $row, $previewRows));
    }

    /** "1", "1st", "1st Year", 2 ... as 1-4, or the value as given when it is not a year level. */
    public static function yearLevel(mixed $value): int|string
    {
        $text = trim((string) $value);

        return preg_match('/^([1-4])(st|nd|rd|th)?(\s*year)?$/i', $text, $match) ? (int) $match[1] : $text;
    }

    /**
     * Gives every row a status (ready, invalid, duplicate) and the reasons, without saving anything.
     */
    private function check(array $rows): array
    {
        // each row's own program (by abbreviation) and year level
        $programs = Program::query()->notArchived()->pluck('id', 'abbreviation')->mapWithKeys(fn ($id, $abbreviation) => [strtoupper($abbreviation) => (int) $id]);

        $normalised = array_map(function (array $row) use ($programs): array {
            $program = strtoupper(trim((string) ($row['program'] ?? '')));
            $yearLevel = self::yearLevel($row['year_level'] ?? '');
            $section = Sections::named($programs[$program] ?? null, $yearLevel, (string) ($row['section'] ?? ''));

            return [
                'row' => (int) $row['row'],
                'id_number' => trim((string) ($row['id_number'] ?? '')),
                'first_name' => trim((string) ($row['first_name'] ?? '')),
                'middle_name' => trim((string) ($row['middle_name'] ?? '')),
                'last_name' => trim((string) ($row['last_name'] ?? '')),
                'suffix' => trim((string) ($row['suffix'] ?? '')),
                'email' => strtolower(trim((string) ($row['email'] ?? ''))),
                'program' => $program,
                'program_id' => $programs[$program] ?? null,
                'year_level' => $yearLevel,
                'section' => strtoupper(trim((string) ($row['section'] ?? ''))),
                'section_id' => $section['id'],
                'section_error' => $section['error'],
            ];
        }, $rows);

        $emailCounts = array_count_values(array_filter(array_column($normalised, 'email'), fn (string $email) => $email !== ''));

        $existing = User::query()
            ->whereIn(DB::raw('LOWER(email)'), array_keys($emailCounts))
            ->pluck('email')
            ->map(fn (string $email) => strtolower($email))
            ->flip();

        // ID numbers: each once in the file, and not on an account already (compared ignoring case)
        $idCounts = array_count_values(array_filter(array_map('strtoupper', array_column($normalised, 'id_number')), fn (string $id) => $id !== ''));
        $existingIds = User::query()
            ->whereIn(DB::raw('UPPER(id_number)'), array_keys($idCounts))
            ->pluck('id_number')
            ->map(fn (string $id) => strtoupper($id))
            ->flip();

        return array_map(function (array $row) use ($emailCounts, $existing, $idCounts, $existingIds): array {
            $messages = Validator::make($row, [
                'id_number' => ['required', 'string', 'max:64'],
                'first_name' => ['required', 'string', 'max:100'],
                'middle_name' => ['nullable', 'string', 'max:100'],
                'last_name' => ['required', 'string', 'max:100'],
                'suffix' => ['nullable', 'string', 'max:20'],
                'email' => ['required', 'string', 'email', 'max:255'],
            ], [], ['id_number' => 'ID number', 'first_name' => 'first name', 'middle_name' => 'middle name', 'last_name' => 'last name'])->errors()->all();

            if ($row['program'] === '') {
                $messages[] = 'The program is required.';
            } elseif ($row['program_id'] === null) {
                $messages[] = "Program \"{$row['program']}\" does not exist.";
            }
            if (! is_int($row['year_level']) || ! array_key_exists($row['year_level'], Enrollment::YEAR_LEVELS)) {
                $messages[] = $row['year_level'] === '' ? 'The year level is required.' : 'The year level must be 1, 2, 3 or 4.';
            }
            if ($row['section_error']) {
                $messages[] = $row['section_error'];
            }

            $status = $messages === [] ? 'ready' : 'invalid';

            if ($row['email'] !== '' && ($emailCounts[$row['email']] ?? 0) > 1) {
                $messages[] = 'Email is duplicated in the uploaded file.';
                $status = 'duplicate';
            } elseif ($row['email'] !== '' && $existing->has($row['email'])) {
                $messages[] = 'Email is already registered.';
                $status = 'duplicate';
            }

            $id = strtoupper($row['id_number']);
            if ($id !== '' && ($idCounts[$id] ?? 0) > 1) {
                $messages[] = 'ID number is duplicated in the uploaded file.';
                $status = 'duplicate';
            } elseif ($id !== '' && $existingIds->has($id)) {
                $messages[] = 'ID number is already registered.';
                $status = 'duplicate';
            }

            return [
                ...Arr::except($row, ['section_error']),
                'status' => $status,
                'reason' => $messages === [] ? null : implode(' ', array_unique($messages)),
            ];
        }, $normalised);
    }

    /**
     * Step 2 (all at once): create Student accounts for the previewed rows the administrator kept.
     * Rows that were not ready are reported as failed; emails registered since the preview are skipped.
     * The queued import does the same one account per job (see UserAccountGenerationJob).
     *
     * @param  array<int, array>  $previewRows  output of preview()
     * @param  array<int, int>|null  $selectedRows  spreadsheet row numbers to import (null = every ready row)
     */
    public function commit(array $previewRows, Role $studentRole, ?array $selectedRows = null): array
    {
        $plan = $this->plan($previewRows, $selectedRows);
        $failures = [];

        foreach ($plan['create'] as $row) {
            $failure = $this->createAccount($row, $studentRole);
            if ($failure !== null) {
                $failures[] = $failure;
            }
        }

        return $this->summary($plan, count($previewRows), $failures);
    }

    /**
     * Sorts previewed rows: `create` = rows to make accounts for; rows that were not ready become errors;
     * ready rows the administrator left out are counted as skipped.
     *
     * @return array{create: array<int, array>, skipped: int, errors: array<int, array>, duplicates: int}
     */
    public function plan(array $previewRows, ?array $selectedRows = null): array
    {
        $selected = $selectedRows === null ? null : array_flip(array_map('intval', $selectedRows));
        $plan = ['create' => [], 'skipped' => 0, 'errors' => [], 'duplicates' => 0];

        foreach ($previewRows as $row) {
            if ($row['status'] !== 'ready') {
                $plan['errors'][] = $this->formatError($row, $row['email'], [$row['reason']]);
                $plan['duplicates'] += $row['status'] === 'duplicate' ? 1 : 0;
            } elseif ($selected !== null && ! isset($selected[(int) $row['row']])) {
                $plan['skipped']++;
            } else {
                $plan['create'][] = $row;
            }
        }

        return $plan;
    }

    /**
     * Creates one Student account (user, profile, program, role, and their enrollment in the current semester, in the
     * row's own program and year level) in a transaction.
     * Returns null when it was created, otherwise ['error' => report row, 'duplicate' => bool].
     */
    public function createAccount(array $row, Role $studentRole): ?array
    {
        $programId = (int) $row['program_id'];
        $yearLevel = (int) $row['year_level'];

        try {
            DB::transaction(function () use ($row, $programId, $studentRole, $yearLevel): void {
                $user = User::create([
                    'email' => $row['email'],
                    'id_number' => $row['id_number'],
                    'password' => Str::random(40),
                ]);

                $user->saveName($row);
                // the starting password "{ID number}-{LAST NAME}" (as a new account), changed at the first sign-in
                $user->update(['password' => $user->resetPassword()]);
                $user->addRole($studentRole);
                app(EnrollmentService::class)->enrollCurrent($user, $programId, $yearLevel, isset($row['section_id']) ? (int) $row['section_id'] : null);
            });

            return null;
        } catch (QueryException $exception) {
            if (User::whereRaw('LOWER(email) = ?', [$row['email']])->exists()) {
                return ['error' => $this->formatError($row, $row['email'], ['Email is already registered.']), 'duplicate' => true];
            }
            if (User::whereRaw('UPPER(id_number) = ?', [strtoupper($row['id_number'])])->exists()) {
                return ['error' => $this->formatError($row, $row['email'], ['ID number is already registered.']), 'duplicate' => true];
            }

            Log::error('Bulk user import failed while saving a row.', [
                'row' => $row['row'],
                'exception' => $exception::class,
            ]);

            return ['error' => $this->formatError($row, $row['email'], ['The row could not be saved due to a database error.']), 'duplicate' => false];
        }
    }

    /**
     * The import result the users page shows.
     *
     * @param  array  $plan  output of plan()
     * @param  array<int, array{error: array, duplicate: bool}>  $failures  createAccount() results that were not null
     */
    public function summary(array $plan, int $processed, array $failures): array
    {
        $errors = [...$plan['errors'], ...array_column($failures, 'error')];

        return [
            'processed' => $processed,
            'imported' => count($plan['create']) - count($failures),
            'skipped' => $plan['skipped'],
            'failed' => count($errors),
            'duplicates' => $plan['duplicates'] + count(array_filter($failures, fn (array $failure) => $failure['duplicate'])),
            'errors' => $errors,
        ];
    }

    /** The password new imported accounts start with (each their own: User::resetPassword). */
    public function defaultPassword(): string
    {
        return 'ID NUMBER-LAST NAME (e.g. 2026-00001-DELACRUZ)';
    }

    private function readRows(UploadedFile $file): array
    {
        try {
            $reader = IOFactory::createReaderForFile($file->getRealPath());
            $reader->setReadDataOnly(true);

            $sheets = $reader->listWorksheetInfo($file->getRealPath());
            if ($sheets === []) {
                throw new InvalidArgumentException('The uploaded file does not contain a worksheet.');
            }

            $sheet = $sheets[0];
            // (the Section column is optional)
            if (! in_array($sheet['totalColumns'] ?? 0, [count(self::HEADERS), count(self::HEADERS) + 1], true)) {
                throw new InvalidArgumentException('The file must contain exactly '.count(self::HEADERS).' columns: '.implode(', ', self::HEADERS).' (and '.self::SECTION_HEADER.', if you like).');
            }

            $reader->setLoadSheetsOnly($sheet['worksheetName']);
            // only the template's columns are read; there is no row limit
            $reader->setReadFilter(new class implements IReadFilter
            {
                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return in_array($columnAddress, UserImportService::readColumns(), true);
                }
            });

            $spreadsheet = $reader->load($file->getRealPath());
            $worksheet = $spreadsheet->getActiveSheet();
            $last = self::COLUMNS[count(self::COLUMNS) - 1];
            $headers = $worksheet->rangeToArray("A1:{$last}1", null, true, false)[0] ?? [];
            $headers = array_map(static function ($header): string {
                $value = trim((string) $header);

                return ltrim($value, "\xEF\xBB\xBF");
            }, $headers);

            $headers = array_pad($headers, count(self::COLUMNS), '');
            $withSection = strcasecmp($headers[count(self::HEADERS)], self::SECTION_HEADER) === 0;
            if (array_slice($headers, 0, count(self::HEADERS)) !== self::HEADERS || (! $withSection && $headers[count(self::HEADERS)] !== '')) {
                throw new InvalidArgumentException('The header row must be exactly: '.implode(', ', self::HEADERS).' (and '.self::SECTION_HEADER.', if you like).');
            }
            $names = [...self::HEADERS, self::SECTION_HEADER];

            $rows = [];
            for ($rowNumber = 2; $rowNumber <= $worksheet->getHighestDataRow(); $rowNumber++) {
                $values = $worksheet->rangeToArray("A{$rowNumber}:{$last}{$rowNumber}", null, true, false)[0] ?? [];
                $values = array_pad(array_slice($values, 0, count($names)), count($names), null);
                if (! $withSection) {
                    $values[count(self::HEADERS)] = null;
                }

                if (count(array_filter($values, static fn ($value): bool => trim((string) $value) !== '')) === 0) {
                    continue;
                }

                $rows[] = ['row' => $rowNumber, ...array_combine($names, array_map(fn ($value) => (string) ($value ?? ''), $values))];
            }

            $spreadsheet->disconnectWorksheets();

            return $rows;
        } catch (InvalidArgumentException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::warning('Bulk user import could not read the uploaded spreadsheet.', [
                'exception' => $exception::class,
            ]);

            throw new InvalidArgumentException('The uploaded file could not be read. Check that it is a valid CSV, XLS, or XLSX file.');
        }
    }

    /** The spreadsheet columns read (the read filter, an anonymous class, asks for them). */
    public static function readColumns(): array
    {
        return self::COLUMNS;
    }

    private function formatError(array $row, string $email, array $messages): array
    {
        return [
            'row' => $row['row'],
            'email' => $email,
            'reason' => implode(' ', array_unique($messages)),
        ];
    }
}
