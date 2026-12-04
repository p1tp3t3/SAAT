<?php

namespace App\Http\Resources\Modules\Admin;

use App\Http\Resources\Resource;
use App\Models\Semester;
use Illuminate\Http\Request;

/**
 * A semester as a picker option ("1st Semester, SY 2026-2027 (current)"). Load schoolYear beforehand.
 *
 * @mixin Semester
 */
class SemesterOptionResource extends Resource
{
    public function toArray(Request $request): array
    {
        $current = $this->isCurrent();

        return [
            'value' => $this->id,
            'label' => $this->label().($current ? ' (current)' : ''),
            'is_current' => $current,
        ];
    }
}
