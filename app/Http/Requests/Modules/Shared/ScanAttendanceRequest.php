<?php

namespace App\Http\Requests\Modules\Shared;

use App\Http\Requests\Concerns\ThrottlesRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Time In / Time Out from the participant activity page (JSON endpoint).
 */
class ScanAttendanceRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 10 check-ins a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [10, 60];
    }

    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'exists:users,id'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
            'face_photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'preflight' => ['nullable', 'boolean'],
            'source' => ['nullable', 'in:manual,qr'],
            'qr_code' => ['nullable', 'string', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'face_photo.image' => 'The captured photo must be an image.',
            'face_photo.max' => 'The captured photo may not be larger than 5 MB.',
        ];
    }
}
