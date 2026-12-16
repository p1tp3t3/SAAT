<?php

namespace App\Http\Requests\Modules\Shared;

use Illuminate\Foundation\Http\FormRequest;

/** An organizer rejects an attendance request: the reason is required. */
class RejectAttendanceRequest extends FormRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500']];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Enter the reason for rejecting this request.'];
    }
}
