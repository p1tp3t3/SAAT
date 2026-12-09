<?php

namespace App\Http\Requests\Modules\Admin;

use App\Models\ReportFilter;
use App\Services\SystemReportService;
use App\Support\ActivityLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the activity log (all optional): ?search (who or what), category, and the period (App\Support\TermFilter:
 * ?school_year, ?semester, or ?period=dates with date_from, date_to).
 */
class ActivityLogIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', Rule::in(array_keys(ActivityLog::CATEGORIES))],
            // the entries one of the cards counts
            'show' => ['nullable', Rule::in(SystemReportService::LOG_KINDS)],
            // what the accounts of a role did
            'role' => ['nullable', Rule::in(ReportFilter::ROLES)],
            'program_id' => ['nullable', 'integer'],
            'year_level' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ];
    }

    public function attributes(): array
    {
        return ['date_from' => 'start date', 'date_to' => 'end date'];
    }

    /** The filters that were given (empty ones left out). */
    public function filters(): array
    {
        return array_filter($this->validated(), fn ($value) => $value !== null && $value !== '');
    }
}
