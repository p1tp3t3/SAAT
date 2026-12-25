<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Enrollment;
use App\Models\User;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * The signed-in user on My Profile: who they are, their program and year level. Load profile, program and
 * currentEnrollment beforehand.
 *
 * @mixin User
 */
class MyProfileResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            'email' => $this->email,
            'avatar_url' => $this->resource->avatarUrl(),
            'id_number' => $this->id_number,
            'contact_number' => $this->profile?->contact_number,
            'program' => $this->program?->program_name,
            'program_abbreviation' => $this->program?->abbreviation,
            'year_level' => Enrollment::yearLevelLabel($this->currentEnrollment?->year_level),
            'section' => $this->currentEnrollment?->section?->name,
            'member_since' => Present::date($this->created_at, 'F d, Y'),
        ];
    }
}
