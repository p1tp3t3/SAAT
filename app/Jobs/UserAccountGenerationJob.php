<?php

namespace App\Jobs;

use App\Models\Role;
use App\Services\UserImportService;
use App\Support\UserImportBatch;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Creates one imported Participant account. A user import dispatches one of these per user as a job batch,
 * so the batch's progress (processed jobs / total jobs) is the import's 0-100 %.
 */
class UserAccountGenerationJob implements ShouldQueue
{
    use Batchable, Queueable;

    /** A row that cannot be saved is reported in the import summary, not retried. */
    public int $tries = 1;

    /**
     * @param  array  $row  a previewed spreadsheet row (row, id_number, first_name, middle_name, last_name, suffix, email, program_id, year_level)
     */
    public function __construct(
        public array $row,
        public int $roleId,
    ) {}

    public function handle(UserImportService $imports): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $role = Role::findOrFail($this->roleId);
        $failure = $imports->createAccount($this->row, $role);

        if (! $this->batch()) {
            return;
        }

        // A failure is recorded instead of thrown: a failed job never counts as processed, so the progress would stop short of 100 %.
        $failure === null
            ? UserImportBatch::recordCreated($this->batch()->id)
            : UserImportBatch::recordFailure($this->batch()->id, $failure);
    }
}
