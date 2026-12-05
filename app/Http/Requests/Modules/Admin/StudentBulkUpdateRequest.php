<?php

namespace App\Http\Requests\Modules\Admin;

use App\Http\Requests\Concerns\ThrottlesRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Users > Bulk Update: a CSV / Excel file of students' ID numbers, programs and year levels.
 */
class StudentBulkUpdateRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 5 uploads in 10 minutes, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [5, 600];
    }

    public function rules(): array
    {
        return [
            'bulk_file' => ['required', 'file', 'extensions:csv,xlsx,xls', 'max:5120'],
            'guidelines_accepted' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'bulk_file.extensions' => 'Upload a CSV, XLSX, or XLS file.',
            'bulk_file.max' => 'The file may not be larger than 5 MB.',
            'guidelines_accepted.accepted' => 'Confirm that you have read the guidelines.',
        ];
    }

    public function attributes(): array
    {
        return ['bulk_file' => 'file'];
    }
}
