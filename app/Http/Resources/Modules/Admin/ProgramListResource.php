<?php

namespace App\Http\Resources\Modules\Admin;

use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Models\ActivitySchedule;
use App\Models\Program;
use Illuminate\Http\Request;

/**
 * A row of the programs list: the program with how many users and activities use it
 * (load the users count beforehand: withCount('users')).
 *
 * @mixin Program
 */
class ProgramListResource extends ProgramResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'users_count' => $this->users_count,
            // those open to it, as on its page
            'activities_count' => ActivitySchedule::query()->notArchived()->forPrograms([$this->id])->distinct()->count('activity_schedules.activity_id'),
            'archived' => $this->isArchived(),
            // nothing uses it: deleted; otherwise archived
            'deletable' => $this->linkedRecordsCount() === 0,
        ];
    }
}
