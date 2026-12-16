<?php

namespace App\Http\Resources\Modules\ProgramHead;

use App\Http\Resources\Resource;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * A student on an activity's roster (ProgramAttendanceService::roster): present / absent / waiting,
 * with their Time In and Time Out; for an activity of several days, the day these are for and the days attended so far.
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
            'id_number' => $user->id_number,
            'email' => $user->email,
            'program' => $user->program?->abbreviation,
            'status' => $status,
            'day' => $this->resource['day'],
            'days_attended' => $this->resource['days_attended'].' of '.$this->resource['days_opened'],
            // for the cards: attended a day so far; not (yet) in on one
            'attended' => $this->resource['days_attended'] > 0,
            'missing' => $this->resource['days_attended'] < max(1, $this->resource['days_opened']),
            'time_in' => Present::date($record?->check_in_time, 'g:i A'),
            'time_out' => Present::date($record?->check_out_time, 'g:i A'),
            'kiosk' => $record?->kiosk?->kiosk_number,
            'kiosk_out' => $record?->kioskOut?->kiosk_number,
        ];
    }
}
