<?php

namespace App\Http\Resources\Modules\Shared\Report;

use App\Http\Resources\Resource;
use App\Models\Enrollment;
use App\Models\ReportFilter;
use Illuminate\Http\Request;

/**
 * A saved report filter, as the Saved Filters table of Generate Report lists it: its name, type, period and program
 * (load program, schoolYear and semester.schoolYear beforehand).
 *
 * @mixin ReportFilter
 */
class ReportFilterResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'type_label' => $this->typeLabel(),
            'period_type' => $this->period === 'term' ? 'School year / semester' : 'Date range',
            'period_label' => $this->period()[2],
            'program' => $this->program?->abbreviation,
            // an administrator's reports: the role (and, for program heads and students, the program)
            'by_role' => $this->isAdminType(),
            'role' => $this->role,
            'role_label' => $this->role,
            'year_level' => $this->year_level,
            'year_level_label' => $this->year_level ? (Enrollment::YEAR_LEVELS[$this->year_level] ?? null) : null,
            // its fields, to apply it on the report page of its type (ReportFilterBar's Saved filters)
            'values' => [
                'period' => $this->period,
                'school_year' => $this->school_year_id ?? $this->semester?->school_year_id,
                'semester' => $this->semester_id,
                'date_from' => $this->date_from?->toDateString(),
                'date_to' => $this->date_to?->toDateString(),
                'program' => $this->program_id,
                'role' => $this->role,
                'year_level' => $this->year_level,
            ],
            'created_at' => $this->created_at?->format('M d, Y h:i A'),
            'created_value' => $this->created_at?->timestamp,
        ];
    }
}
