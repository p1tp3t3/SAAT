<?php

namespace App\Http\Resources\Modules\Admin;

use App\Http\Resources\Modules\Shared\ProgramResource;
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
            'activities_count' => $this->activities()->count(),
            'archived' => $this->isArchived(),
            // nothing uses it: deleted; otherwise archived
            'deletable' => $this->linkedRecordsCount() === 0,
        ];
    }
}
