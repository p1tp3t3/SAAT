<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Program;
use Illuminate\Http\Request;

/**
 * A program: id, name and abbreviation (pickers, a user's or an activity's programs).
 *
 * @mixin Program
 */
class ProgramResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'program_name' => $this->program_name,
            'abbreviation' => $this->abbreviation,
        ];
    }
}
