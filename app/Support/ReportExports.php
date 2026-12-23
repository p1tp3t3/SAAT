<?php

namespace App\Support;

use App\Events\ReportProgressEvent;
use App\Http\Resources\Modules\Shared\Report\ReportExportResource;
use App\Jobs\GenerateReportJob;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * A report made in a queue job (GenerateReportJob): the job runs the report's queries and draws its PDF, keeping the PDF
 * and its progress (0-100 %) in the cache for an hour; nothing is saved in the storage. Opening the report only sends
 * that PDF (ReportExportController::file).
 * Its state: id, user_id, kind, title, status (queued, running, done, failed), progress, step (what it is doing), error.
 */
class ReportExports
{
    /** How long a report can still be opened after it is made. */
    public const MINUTES = 60;

    /** The size of each piece of a saved PDF (base64), under MySQL's usual 1 MB at once. */
    private const PIECE = 700_000;

    /** Starts one: the job is queued (run right away when the queue is "sync"). */
    public static function start(User $user, string $kind, array $params, string $title): array
    {
        $id = (string) Str::uuid();
        self::put($id, ['id' => $id, 'user_id' => $user->id, 'kind' => $kind, 'title' => $title, 'status' => 'queued', 'progress' => 0, 'error' => null]);
        GenerateReportJob::dispatch($id, $kind, $params, $user->id);

        return self::get($id);
    }

    public static function get(string $id): ?array
    {
        return Cache::get(self::key($id));
    }

    /** Changes its state (status, progress, error), and tells its maker's open page (over Reverb). */
    public static function update(string $id, array $changes): void
    {
        if ($state = self::get($id)) {
            self::put($id, $state = [...$state, ...$changes]);
            // the page also checks now and then: a report is still made when Reverb is not running
            rescue(fn () => ReportProgressEvent::dispatch($state['user_id'], ReportExportResource::make($state)->resolve()), report: false);
        }
    }

    /**
     * The finished PDF and its file name. Kept in pieces: the database cache takes at most about 1 MB at once
     * (MySQL's max_allowed_packet).
     */
    public static function savePdf(string $id, string $pdf, string $fileName): void
    {
        $pieces = str_split(base64_encode($pdf), self::PIECE);
        foreach ($pieces as $index => $piece) {
            Cache::put(self::key($id).':pdf:'.$index, $piece, now()->addMinutes(self::MINUTES));
        }
        Cache::put(self::key($id).':pdf', ['file' => $fileName, 'pieces' => count($pieces)], now()->addMinutes(self::MINUTES));
    }

    /** @return array{0: string, 1: string}|null  the PDF and its file name */
    public static function pdf(string $id): ?array
    {
        $saved = Cache::get(self::key($id).':pdf');
        if (! $saved) {
            return null;
        }
        $pieces = collect(range(0, $saved['pieces'] - 1))->map(fn (int $index) => Cache::get(self::key($id).':pdf:'.$index));

        return $pieces->contains(null) ? null : [base64_decode($pieces->implode('')), $saved['file']];
    }

    private static function put(string $id, array $state): void
    {
        Cache::put(self::key($id), $state, now()->addMinutes(self::MINUTES));
    }

    private static function key(string $id): string
    {
        return 'report-export:'.$id;
    }
}
