<?php

namespace App\Http\Resources\Modules\Shared\Report;

use App\Http\Resources\Resource;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * One row of the participation report: the participant, their check-ins (attendances_count) and their
 * attendance numbers (AttendanceAnalyticsService::participantStats).
 *
 * @mixin User
 */
class ParticipationReportResource extends Resource
{
    /**
     * @param  array{attendance_rate: ?float}  $stats
     */
    public function __construct(User $user, private array $stats)
    {
        parent::__construct($user);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'attendances_count' => $this->attendances_count,
            'attendance_rate' => $this->stats['attendance_rate'],
        ];
    }
}
