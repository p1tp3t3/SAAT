<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Services\BackupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Backups (administrators): making a backup of the database and the uploaded files, downloading and deleting them
 * (App\Services\BackupService).
 */
class BackupController extends Controller
{
    public function __construct(private BackupService $backups) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Backups/Index', [
            'backups' => $this->backups->all()->map(fn (array $backup) => [
                'name' => $backup['name'],
                'size' => $backup['size'],
                'created_at' => $backup['created_at']->format('M d, Y g:i A'),
                'created_ago' => $backup['created_at']->diffForHumans(),
                'contents' => $backup['database_only'] ? 'Database' : 'Database + files',
            ])->values(),
        ]);
    }

    /** API: makes a backup (?files=0: the database only). */
    public function store(Request $request): JsonResponse
    {
        // a big database or many photos can take a while
        set_time_limit(600);
        ini_set('memory_limit', '1024M');

        $name = $this->backups->create($request->user()?->name, $request->boolean('files', true));

        return response()->json(['message' => "Backup {$name} created.", 'name' => $name]);
    }

    public function download(string $backup): BinaryFileResponse
    {
        $path = $this->backups->path($backup);
        abort_unless($path, 404);

        return response()->download($path, $backup, ['Content-Type' => 'application/zip']);
    }

    /** API: deletes a backup. */
    public function destroy(string $backup): JsonResponse
    {
        abort_unless($this->backups->delete($backup), 404);

        return response()->json(['message' => "Backup {$backup} deleted."]);
    }
}
