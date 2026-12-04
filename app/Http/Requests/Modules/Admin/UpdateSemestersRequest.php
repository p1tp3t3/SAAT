<?php

namespace App\Http\Requests\Modules\Admin;

use App\Http\Requests\Concerns\ThrottlesRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The start and end dates of a school year's 1st and 2nd semesters. The rules between the dates (order,
 * no overlap, within the school year) are checked by SchoolYearService::updateSemesters.
 */
class UpdateSemestersRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 10 semester date saves a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [10, 60];
    }

    public function rules(): array
    {
        return [
            'first_start' => ['required', 'date_format:Y-m-d'],
            'first_end' => ['required', 'date_format:Y-m-d'],
            'second_start' => ['required', 'date_format:Y-m-d'],
            'second_end' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function messages(): array
    {
        return [
            '*.required' => 'Choose a date.',
            '*.date_format' => 'Enter a valid date.',
        ];
    }
}
