<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * A program head in the activity calendar's legend: no name, the programs they head and their colour.
 * Load headedPrograms beforehand.
 *
 * @mixin User
 */
class CalendarLegendResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'key' => 'head-'.$this->id,
            'role' => 'Program Head',
            'label' => $this->headedPrograms->pluck('abbreviation')->sort()->implode(', ') ?: null,
            'colors' => [$this->displayColor()],
        ];
    }
}
