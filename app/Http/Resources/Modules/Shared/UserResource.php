<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Enrollment;
use App\Models\User;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * A user account: program, current year level, the programs a Program Head holds, and roles.
 * Load roles, program, headedPrograms and currentEnrollment beforehand.
 *
 * @mixin User
 */
class UserResource extends Resource
{
    public function __construct(User $user, private bool $withRoles = true)
    {
        parent::__construct($user);
    }

    public function toArray(Request $request): array
    {
        $isHead = $this->hasRole('Program Head');
        $enrollmentLoaded = $this->relationLoaded('currentEnrollment');

        return [
            'id' => $this->id,
            'name' => $this->name,
            // first_name, middle_name, last_name, suffix (the edit form)
            ...$this->resource->nameParts(),
            'email' => $this->email,
            'id_number' => $this->id_number,
            'avatar_url' => $this->avatarUrl(),
            'activate' => (bool) $this->activate,
            // a staff account's colour (its activities on the calendar)
            'color' => $this->color,
            'display_color' => $this->resource->displayColor(),
            // only an account with nothing linked to it can be deleted (the list loads the counts)
            'deletable' => isset($this->attendances_count) ? ! $this->resource->hasLinkedRecords() : null,
            'program_id' => $this->program_id,
            'program' => ProgramResource::one($this->program),
            // a student's year level in the current semester
            'year_level' => $enrollmentLoaded ? $this->currentEnrollment?->year_level : null,
            'year_level_label' => $enrollmentLoaded ? Enrollment::yearLevelLabel($this->currentEnrollment?->year_level) : null,
            // and their section in it (a program divided into sections)
            'section_id' => $enrollmentLoaded ? $this->currentEnrollment?->sectionId() : null,
            'section' => $enrollmentLoaded ? $this->currentEnrollment?->section?->name : null,
            // programs a Program Head holds (empty for everyone else)
            'program_ids' => $isHead ? $this->headedProgramIds() : [],
            'headed_programs' => $isHead ? $this->headedPrograms->pluck('abbreviation')->values()->all() : [],
            // a page of its own under Users (not the administrator or the activity organizer: one of each)
            'has_page' => $this->resource->hasAccountPage(),
            'roles' => $this->withRoles ? RoleResource::many($this->roles, false) : [],
            'created_at' => Present::date($this->created_at),
            'created_at_long' => Present::date($this->created_at, 'F d, Y'),
        ];
    }
}
