<?php

namespace App\Http\Requests\Modules\Admin;

use App\Http\Requests\Concerns\ThrottlesRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Bulk participant import from a CSV / Excel file.
 */
class ImportUsersRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 5 import uploads in 10 minutes, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [5, 600];
    }

    public function rules(): array
    {
        return [
            // each user's program and year level are columns of the file
            'import_file' => ['required', 'file', 'extensions:csv,xlsx,xls', 'max:5120'],
            'guidelines_accepted' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'import_file.extensions' => 'Upload a CSV, XLSX, or XLS file.',
            'import_file.max' => 'The import file may not be larger than 5 MB.',
            'guidelines_accepted.accepted' => 'Confirm that you have read the import guidelines.',
        ];
    }

    public function attributes(): array
    {
        return [
            'import_file' => 'import file',
        ];
    }
}
