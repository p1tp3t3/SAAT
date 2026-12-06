<?php

namespace App\Http\Resources\Modules\Admin;

use App\Http\Resources\Resource;
use Illuminate\Http\Request;

/**
 * A backup on the Backups page (App\Services\BackupService::all(): name, size, created_at, database_only).
 */
class BackupResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->resource['name'],
            'size' => $this->resource['size'],
            'created_at' => $this->resource['created_at']->format('M d, Y g:i A'),
            'created_ago' => $this->resource['created_at']->diffForHumans(),
            'contents' => $this->resource['database_only'] ? 'Database' : 'Database + files',
        ];
    }
}
