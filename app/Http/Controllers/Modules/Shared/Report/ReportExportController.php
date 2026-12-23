<?php

namespace App\Http\Controllers\Modules\Shared\Report;

use App\Http\Controllers\Controller;
use App\Http\Resources\Modules\Shared\Report\ReportExportResource;
use App\Support\ReportExports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * The reports made in the queue (ReportExports), each only for the one who asked for it: its progress, then its PDF,
 * made in the job (shown in the browser, or downloaded with ?download=1). Nothing is kept in the storage.
 */
class ReportExportController extends Controller
{
    /** Its progress (0-100 %), and once done where to open it. */
    public function show(Request $request, string $export): JsonResponse
    {
        return response()->json(['export' => ReportExportResource::one($this->state($request, $export))]);
    }

    public function file(Request $request, string $export)
    {
        $state = $this->state($request, $export);
        abort_unless($state['status'] === 'done' && ($saved = ReportExports::pdf($export)), 404, 'This report is not ready, or it has expired: generate it again.');

        [$pdf, $fileName] = $saved;

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition($request->boolean('download') ? 'attachment' : 'inline', $fileName),
        ]);
    }

    /** Its state: theirs only (one that has expired: not found). */
    private function state(Request $request, string $export): array
    {
        $state = ReportExports::get($export);
        abort_unless($state && (int) $state['user_id'] === (int) $request->user()->id, 404, 'This report has expired: generate it again.');

        return $state;
    }
}
