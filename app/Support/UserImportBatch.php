<?php

namespace App\Support;

use App\Jobs\UserAccountGenerationJob;
use App\Models\Role;
use App\Models\User;
use App\Services\UserImportService;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;

/**
 * A committed user import running on the queue: one UserAccountGenerationJob per account, in one job batch.
 * What the jobs don't know (who started it, rows that were skipped or invalid, failed accounts) is kept in the cache
 * under the batch id until the result is shown.
 */
class UserImportBatch
{
    private const CONTEXT = 'user-import-batch:';

    private const FAILURES = 'user-import-batch-failures:';

    private const CREATED = 'user-import-batch-created:';

    private const TTL_HOURS = 24;

    /**
     * Dispatches one job per account to create and returns the batch.
     *
     * @param  array  $plan  UserImportService::plan() output
     */
    public static function start(User $admin, array $plan, int $processed, Role $participantRole): Batch
    {
        $jobs = array_map(fn (array $row) => new UserAccountGenerationJob($row, $participantRole->id), $plan['create']);

        $batch = Bus::batch($jobs)
            ->name('Import users ('.count($jobs).')')
            ->allowFailures()
            ->dispatch();

        Cache::put(self::CONTEXT.$batch->id, [
            'user_id' => $admin->id,
            'processed' => $processed,
            // the rows themselves are in the jobs; only the counts and errors are kept here
            'plan' => ['skipped' => $plan['skipped'], 'errors' => $plan['errors'], 'duplicates' => $plan['duplicates']],
        ], now()->addHours(self::TTL_HOURS));
        // add, not put: with a synchronous queue the jobs have already run (and counted) by now
        Cache::add(self::CREATED.$batch->id, 0, now()->addHours(self::TTL_HOURS));

        return $batch;
    }

    /** Called by a job that created its account. */
    public static function recordCreated(string $batchId): void
    {
        self::locked($batchId, function () use ($batchId) {
            Cache::put(self::CREATED.$batchId, (int) Cache::get(self::CREATED.$batchId, 0) + 1, now()->addHours(self::TTL_HOURS));
        });
    }

    /** Called by a job whose account could not be created. */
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
        Cache::lock('user-import-batch-lock:'.$batchId, 10)->block(10, $update);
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
            'created' => (int) Cache::get(self::CREATED.$batch->id, 0),
            'failed' => count(Cache::get(self::FAILURES.$batch->id, [])),
        ];
    }

    /**
     * The finished import's summary (same shape as UserImportService::commit()), then forgets the batch.
     * Counts the accounts the jobs actually created, so a cancelled batch reports only those.
     */
    public static function result(Batch $batch, UserImportService $imports): array
    {
        $context = Cache::get(self::CONTEXT.$batch->id);
        $failures = Cache::get(self::FAILURES.$batch->id, []);
        $plan = $context['plan'];

        // accounts tried = created + failed (jobs skipped after a cancel tried nothing)
        $plan['create'] = array_fill(0, (int) Cache::get(self::CREATED.$batch->id, 0) + count($failures), null);

        Cache::forget(self::CONTEXT.$batch->id);
        Cache::forget(self::FAILURES.$batch->id);
        Cache::forget(self::CREATED.$batch->id);

        return $imports->summary($plan, $context['processed'], $failures);
    }
}
