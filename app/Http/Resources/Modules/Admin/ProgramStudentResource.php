<?php

namespace App\Http\Resources\Modules\Admin;

use App\Http\Resources\Resource;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * A student of a program (the program's view): name, ID number, email, year level and section in the current semester
 * (load currentEnrollment beforehand).
 *
 * @mixin User
 */
class ProgramStudentResource extends Resource
{
    public function toArray(Request $request): array
    {
        $yearLevel = $this->currentEnrollment?->year_level;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'id_number' => $this->id_number,
            'email' => $this->email,
            'year_level' => $yearLevel,
            'year_level_label' => $yearLevel ? Enrollment::YEAR_LEVELS[$yearLevel] ?? null : null,
            'section' => $this->currentEnrollment?->section?->name,
        ];
    }
}
