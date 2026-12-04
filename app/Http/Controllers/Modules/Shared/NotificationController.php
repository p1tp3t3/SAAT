<?php

namespace App\Http\Controllers\Modules\Shared;

use App\Http\Controllers\Controller;
use App\Models\DismissedNotification;
use App\Support\Notifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    /**
     * Every notification of the last PAGE_LOOKBACK_DAYS days (the bell shows only the latest few).
     */
    public function index(Request $request): Response
    {
        return Inertia::render('Shared/Notifications/Index', [
            'items' => $this->listed($request),
            'lookbackDays' => Notifications::PAGE_LOOKBACK_DAYS,
        ]);
    }

    /**
     * API: deletes one notification (only one the user has): it is left out of their bell and page from then on.
     */
    public function destroy(Request $request, string $notification): JsonResponse
    {
        abort_unless(collect($this->listed($request))->contains('id', $notification), 404);

        $this->dismiss($request, [$notification]);

        return $this->deleted($request, [$notification], 'Notification deleted.');
    }

    /**
     * API: deletes every notification the user has right now (new ones still come in).
     */
    public function clear(Request $request): JsonResponse
    {
        $ids = collect($this->listed($request))->pluck('id')->all();
        $this->dismiss($request, $ids);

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

    /** The user's notifications as the notifications page lists them. */
    private function listed(Request $request): array
    {
        return Notifications::forUser($request->user(), Notifications::PAGE_LIMIT, Notifications::PAGE_LOOKBACK_DAYS);
    }

    /** Remembers the deleted ids, and forgets ones too old to be listed again. */
    private function dismiss(Request $request, array $ids): void
    {
        $userId = $request->user()->id;
        $now = now();

        DismissedNotification::upsert(
            array_map(fn (string $id) => ['user_id' => $userId, 'notification_id' => $id, 'created_at' => $now, 'updated_at' => $now], $ids),
            ['user_id', 'notification_id'],
            ['updated_at'],
        );

        DismissedNotification::where('user_id', $userId)
            ->where('updated_at', '<', $now->copy()->subDays(Notifications::PAGE_LOOKBACK_DAYS + 1))
            ->delete();
    }
}
