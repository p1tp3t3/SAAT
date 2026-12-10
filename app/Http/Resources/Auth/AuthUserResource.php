<?php

namespace App\Http\Resources\Auth;

use App\Http\Resources\Resource;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The signed-in user, shared with every page (auth.user): roles, the role flags the layout uses, and program.
 * Load roles and program beforehand.
 *
 * @mixin User
 */
class AuthUserResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified_at' => $this->email_verified_at,
            'avatar_url' => $this->avatarUrl(),
            'roles' => $this->roles->pluck('name')->values(),
            'role' => $this->primaryRoleName(),
            'is_admin' => $this->hasRole('Administrator'),
            'is_organizer' => $this->hasRole('Activity Organizer'),
            'is_program_head' => $this->hasRole('Program Head'),
            'is_participant' => $this->hasRole('Participant'),
            'program' => $this->program?->only(['id', 'program_name', 'abbreviation']),
            // a student's year level this semester ("2nd Year"), for the sidebar
            'year_level_label' => $this->hasRole('Participant') ? Enrollment::yearLevelLabel($this->currentEnrollment?->year_level) : null,
            // a program head's programs ("BSHM, BSTM"), for the sidebar
            'headed_programs' => $this->hasRole('Program Head') ? $this->headedPrograms()->orderBy('abbreviation')->pluck('abbreviation')->values() : [],
        ];
    }
}
