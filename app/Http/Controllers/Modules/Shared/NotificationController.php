<?php

namespace App\Http\Controllers\Modules\Shared;

use App\Http\Controllers\Controller;
use App\Support\Notifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The user's notifications (the notifications table, App\Models\Notification): the page, marking them read, and deleting them.
 */
class NotificationController extends Controller
{
    /** The latest PAGE_LIMIT notifications (the bell shows only a few). */
    public function index(Request $request): Response
    {
        return Inertia::render('Shared/Notifications/Index', [
            'items' => Notifications::forUser($request->user(), Notifications::PAGE_LIMIT),
            'pageLimit' => Notifications::PAGE_LIMIT,
        ]);
    }

    /** API: marks every notification of the user as read. */
    public function markAllRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['message' => 'All notifications marked as read.', 'notifications' => Notifications::forUser($request->user())]);
    }

    /** API: marks one notification as read (opening it). */
    public function markRead(Request $request, int $notification): JsonResponse
    {
        $found = $request->user()->notifications()->whereKey($notification)->first();
        abort_unless($found, 404);
        $found->markAsRead();

        return response()->json(['message' => 'Notification marked as read.']);
    }

    /** API: deletes one notification of the user. */
    public function destroy(Request $request, int $notification): JsonResponse
    {
        abort_unless($request->user()->notifications()->whereKey($notification)->delete() > 0, 404);

        return $this->deleted($request, [$notification], 'Notification deleted.');
    }

    /** API: deletes every notification of the user (new ones still come in). */
    public function clear(Request $request): JsonResponse
    {
        $ids = $request->user()->notifications()->pluck('id')->all();
        $request->user()->notifications()->delete();

        return $this->deleted($request, $ids, count($ids) === 1 ? '1 notification deleted.' : count($ids).' notifications deleted.');
    }

    /** The answer: what was deleted, and the bell's list without it (the page updates in place). */
    private function deleted(Request $request, array $ids, string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'deleted' => $ids,
            'notifications' => Notifications::forUser($request->user()),
        ]);
    }
}
