<?php

namespace App\Jobs;

use App\Services\StudentBulkUpdateService;
use App\Support\StudentBulkUpdateBatch;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Updates one student's program and year level (their enrollment in the current semester). A bulk update dispatches
 * one of these per student as a job batch, so the batch's progress (processed jobs / total jobs) is the update's 0-100 %.
 */
class UpdateStudentEnrollmentJob implements ShouldQueue
{
    use Batchable, Queueable;

    /** A student that cannot be updated is reported in the summary, not retried. */
    public int $tries = 1;

    /**
     * @param  array  $row  a reviewed row still ready to save (StudentBulkUpdateService::plan()): row, id_number, name, user_id, program, program_id, year_level
     */
    public function __construct(public array $row) {}

    public function handle(StudentBulkUpdateService $service): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $failure = $service->updateStudent($this->row);

        if (! $this->batch()) {
            return;
        }

        // A failure is recorded instead of thrown: a failed job never counts as processed, so the progress would stop short of 100 %.
        $failure === null
            ? StudentBulkUpdateBatch::recordUpdated($this->batch()->id)
            : StudentBulkUpdateBatch::recordFailure($this->batch()->id, $failure);
    }
}
