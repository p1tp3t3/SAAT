<?php

namespace App\Support;

use App\Jobs\UpdateStudentEnrollmentJob;
use App\Models\User;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;

/**
 * A committed students' bulk update running on the queue: one UpdateStudentEnrollmentJob per student, in one job batch.
 * What the jobs don't know (who started it, rows skipped at commit, failed students, the count updated) is kept in the
 * cache under the batch id until the result is shown.
 */
class StudentBulkUpdateBatch
{
    private const CONTEXT = 'student-bulk-update-batch:';

    private const FAILURES = 'student-bulk-update-batch-failures:';

    private const UPDATED = 'student-bulk-update-batch-updated:';

    private const TTL_HOURS = 24;

    /**
     * Dispatches one job per student to update and returns the batch.
     *
     * @param  array  $plan  StudentBulkUpdateService::plan() output
     */
    public static function start(User $admin, array $plan): Batch
    {
        $jobs = array_map(fn (array $row) => new UpdateStudentEnrollmentJob($row), $plan['update']);

        $batch = Bus::batch($jobs)
            ->name('Bulk update students ('.count($jobs).')')
            ->allowFailures()
            ->dispatch();

        Cache::put(self::CONTEXT.$batch->id, ['user_id' => $admin->id, 'skipped' => $plan['skipped']], now()->addHours(self::TTL_HOURS));
        // add, not put: with a synchronous queue the jobs have already run (and counted) by now
        Cache::add(self::UPDATED.$batch->id, 0, now()->addHours(self::TTL_HOURS));

        return $batch;
    }

    /** Called by a job that updated its student. */
    public static function recordUpdated(string $batchId): void
    {
        self::locked($batchId, function () use ($batchId) {
            Cache::put(self::UPDATED.$batchId, (int) Cache::get(self::UPDATED.$batchId, 0) + 1, now()->addHours(self::TTL_HOURS));
        });
    }

    /** Called by a job whose student could not be updated. */
    public static function recordFailure(string $batchId, array $failure): void
    {
        self::locked($batchId, function () use ($batchId, $failure) {
            $failures = Cache::get(self::FAILURES.$batchId, []);
            $failures[] = $failure;
            Cache::put(self::FAILURES.$batchId, $failures, now()->addHours(self::TTL_HOURS));
        });
    }

    /** Jobs can run in parallel (several workers): counts are read and written under one lock per batch. */
    private static function locked(string $batchId, callable $update): void
    {
        Cache::lock('student-bulk-update-batch-lock:'.$batchId, 10)->block(10, $update);
    }

    /** The batch, if it exists and was started by this administrator. */
    public static function find(string $batchId, User $admin): ?Batch
    {
        $context = Cache::get(self::CONTEXT.$batchId);

        if (! is_array($context) || (int) $context['user_id'] !== (int) $admin->id) {
            return null;
        }

        return Bus::findBatch($batchId);
    }

    /** What the progress page shows. */
    public static function status(Batch $batch): array
    {
        return [
            'id' => $batch->id,
            'total' => $batch->totalJobs,
            'processed' => $batch->processedJobs(),
            'progress' => $batch->progress(),
            'finished' => $batch->finished(),
            'cancelled' => $batch->cancelled(),
            'updated' => (int) Cache::get(self::UPDATED.$batch->id, 0),
            'failed' => count(Cache::get(self::FAILURES.$batch->id, [])),
        ];
    }

    /**
     * The finished update's summary: ['updated', 'skipped', 'failed', 'failures' => [...], 'cancelled'], then forgets the batch.
     * Counts the students the jobs actually updated, so a stopped batch reports only those.
     */
    public static function result(Batch $batch): array
    {
        $context = Cache::get(self::CONTEXT.$batch->id);
        $failures = Cache::get(self::FAILURES.$batch->id, []);
        $updated = (int) Cache::get(self::UPDATED.$batch->id, 0);

        Cache::forget(self::CONTEXT.$batch->id);
        Cache::forget(self::FAILURES.$batch->id);
        Cache::forget(self::UPDATED.$batch->id);

        return [
            'updated' => $updated,
            'skipped' => (int) ($context['skipped'] ?? 0),
            'failed' => count($failures),
            'failures' => $failures,
            'not_run' => $batch->cancelled() ? max(0, $batch->totalJobs - $updated - count($failures)) : 0,
        ];
    }
}
