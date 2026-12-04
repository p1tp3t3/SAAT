<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Admin\ActivityLogIndexRequest;
use App\Http\Resources\Modules\Admin\ActivityLogResource;
use App\Models\ActivityLog;
use App\Support\ActivityLog as Log;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The users' activity log (administrators): every change people made, and every sign-in, newest first.
 */
class ActivityLogController extends Controller
{
    /** Shown at most (the filters narrow it down). */
    public const LIMIT = 500;

    public function index(ActivityLogIndexRequest $request): Response
    {
        $filters = $request->filters();

        $query = ActivityLog::query()
            ->with('user.roles')
            ->when($filters['category'] ?? null, fn (Builder $query, string $category) => $query->where('category', $category))
            ->when($filters['date_from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', '<=', $date))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(fn (Builder $match) => $match
                ->where('description', 'like', "%{$search}%")
                ->orWhere('ip_address', 'like', "%{$search}%")
                ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))));

        return Inertia::render('Admin/ActivityLogs/Index', [
            'entries' => ActivityLogResource::many((clone $query)->latest('created_at')->latest('id')->limit(self::LIMIT)->get()),
            'total' => $query->count(),
            'limit' => self::LIMIT,
            'filters' => $filters,
            'categories' => collect(Log::CATEGORIES)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
            'today' => [
                'changes' => ActivityLog::whereDate('created_at', today())->where('category', '!=', 'auth')->count(),
                'sign_ins' => ActivityLog::whereDate('created_at', today())->where('action', 'login')->count(),
                'failed_sign_ins' => ActivityLog::whereDate('created_at', today())->whereIn('action', ['login.failed', 'login.refused'])->count(),
            ],
        ]);
    }
}
