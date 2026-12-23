<?php

namespace App\Http\Resources\Modules\Shared\Report;

use App\Http\Resources\Resource;
use Illuminate\Http\Request;

/**
 * A report being made in the queue (App\Support\ReportExports: its state, an array): its progress (0-100 %), and once it
 * is done where it is opened (url) or downloaded (download_url). The links are relative: the progress is also sent by
 * the queue worker, which does not know the address the page was opened on.
 */
class ReportExportResource extends Resource
{
    public function toArray(Request $request): array
    {
        $done = $this->resource['status'] === 'done';

        return [
            'id' => $this->resource['id'],
            'title' => $this->resource['title'],
            'status' => $this->resource['status'],
            'progress' => (int) $this->resource['progress'],
            'step' => $this->resource['step'] ?? null,
            'error' => $this->resource['error'],
            'url' => $done ? route('reports.exports.file', $this->resource['id'], false) : null,
            'download_url' => $done ? route('reports.exports.file', [$this->resource['id'], 'download' => 1], false) : null,
        ];
    }
}
