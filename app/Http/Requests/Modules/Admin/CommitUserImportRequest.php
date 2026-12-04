<?php

namespace App\Http\Requests\Modules\Admin;

use App\Http\Requests\Concerns\ThrottlesRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Confirms a previewed user import: `rows` are the spreadsheet row numbers the administrator kept.
 */
class CommitUserImportRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 3 import commits in 10 minutes, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [3, 600];
    }

    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'min:1'],
            'rows.*' => ['integer', 'min:2', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            'rows.required' => 'Select at least one user to import.',
            'rows.min' => 'Select at least one user to import.',
        ];
    }
}
