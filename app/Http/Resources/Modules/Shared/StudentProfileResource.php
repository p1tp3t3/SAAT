<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Enrollment;
use App\Models\User;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * A student on their profile page (About tab): who they are, and their program and current year level. Load
 * profile, program and currentEnrollment beforehand.
 *
 * @mixin User
 */
class StudentProfileResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'first_name' => $this->profile?->first_name,
            'middle_name' => $this->profile?->middle_name,
            'last_name' => $this->profile?->last_name,
            'suffix' => $this->profile?->suffix,
            'email' => $this->email,
            'id_number' => $this->id_number,
            'contact_number' => $this->profile?->contact_number,
            'avatar_url' => $this->resource->avatarUrl(),
            'active' => (bool) $this->activate,
            'program' => $this->program?->abbreviation,
            'program_name' => $this->program?->program_name,
            'year_level' => Enrollment::yearLevelLabel($this->currentEnrollment?->year_level),
            'section' => $this->currentEnrollment?->section?->name,
            'joined' => Present::date($this->created_at, 'M d, Y'),
        ];
    }
}
