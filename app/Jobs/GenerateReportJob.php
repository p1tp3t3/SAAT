<?php

namespace App\Jobs;

use App\Http\Controllers\Modules\Shared\Report\AnalyticsController;
use App\Http\Controllers\Modules\Shared\Report\RecordReportController;
use App\Http\Controllers\Modules\Shared\Report\ReportGeneratorController;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\ReportFilter;
use App\Models\User;
use App\Support\PdfReport;
use App\Support\ReportExports;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Makes a report in the queue (ReportExports): runs its queries, then draws its PDF; the progress goes from 0 to 100 % as
 * it goes, and the PDF is kept in the cache (not in the storage) until it is opened or downloaded.
 * kind: filter (a saved report filter: params.filter), student (params.student), activity (params.activity), series (params.series).
 */
class GenerateReportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    /** Reports have their own queue ("reports", with its own worker), so attendance and other jobs never wait behind one. */
    public function __construct(public string $id, public string $kind, public array $params, public int $userId)
    {
        $this->onQueue('reports');
    }

    public function handle(): void
    {
        // a report of a few thousand rows needs more than PHP's usual 128 MB
        ini_set('memory_limit', '1024M');
        ReportExports::update($this->id, ['status' => 'running', 'progress' => 5, 'step' => 'Gathering the records...']);

        $user = User::findOrFail($this->userId);
        // the queries: up to 50 % (each step of them moves it on: they count 10-80)
        $progress = fn (int $percent) => ReportExports::update($this->id, ['progress' => min(50, max(5, 5 + intdiv($percent, 2)))]);
        $progress(10);

        [$view, $data, $name] = match ($this->kind) {
            'filter' => app(ReportGeneratorController::class)->build($user, ReportFilter::findOrFail($this->params['filter']), $progress),
            'student' => app(RecordReportController::class)->buildStudent($user, User::findOrFail($this->params['student']), $progress),
            'activity' => app(RecordReportController::class)->buildActivity($user, ActivitySchedule::findOrFail($this->params['activity']), $progress),
            'series' => app(AnalyticsController::class)->buildSeries($user, Activity::findOrFail($this->params['series']), $progress),
        };

        // the PDF: 55-95 %, moving on with each page drawn (how many there will be is not known: each page moves it
        // a little less than the one before, so a long report still moves: 10 pages 66 %, 50 pages 81 %, 200 pages 90 %)
        ReportExports::update($this->id, ['progress' => 55, 'step' => 'Drawing the PDF...']);
        $shown = 55;
        $pdf = PdfReport::make($view, [...$data, 'generatedAt' => now(), 'generatedBy' => $user->name], onPage: function (int $pages) use (&$shown) {
            $percent = 55 + intdiv(40 * $pages, $pages + 25);
            if ($percent > $shown) {
                $shown = $percent;
                ReportExports::update($this->id, ['progress' => $percent, 'step' => "Drawing the PDF: page {$pages}..."]);
            }
        });

        ReportExports::update($this->id, ['progress' => 97, 'step' => 'Almost done...']);
        ReportExports::savePdf($this->id, $pdf->output(), $name.'_'.now()->format('Y-m-d_H-i-s').'.pdf');
        ReportExports::update($this->id, ['status' => 'done', 'progress' => 100, 'step' => null]);
    }

    public function failed(?Throwable $exception): void
    {
        ReportExports::update($this->id, ['status' => 'failed', 'error' => 'The report could not be made. Please try again.']);
    }
}
