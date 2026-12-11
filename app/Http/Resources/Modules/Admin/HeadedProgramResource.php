<?php

namespace App\Http\Resources\Modules\Admin;

use App\Http\Resources\Resource;
use App\Models\Program;
use Illuminate\Http\Request;

/**
 * A program a program head handles: its name, and a link to its page.
 *
 * @mixin Program
 */
class HeadedProgramResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'abbreviation' => $this->abbreviation,
            'program_name' => $this->program_name,
            'url' => route('admin.programs.show', $this->resource),
        ];
    }
}
