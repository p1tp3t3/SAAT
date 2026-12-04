<?php

namespace App\Http\Resources\Modules\ProgramHead;

use App\Http\Resources\Resource;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * A student on an activity's roster (ProgramAttendanceService::roster): present / absent / waiting,
 * with their Time In and Time Out.
 */
class RosterResource extends Resource
{
    /**
     * @param  array  $entry  one item of ProgramAttendanceService::roster
     */
    public function __construct(array $entry)
    {
        parent::__construct($entry);
    }

    public function toArray(Request $request): array
    {
        ['user' => $user, 'record' => $record, 'status' => $status] = $this->resource;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'program' => $user->program?->abbreviation,
            'status' => $status,
            'time_in' => Present::date($record?->check_in_time, 'g:i A'),
            'time_out' => Present::date($record?->check_out_time, 'g:i A'),
        ];
    }
}
