<?php

namespace App\Http\Requests\Modules\Shared;

use Illuminate\Foundation\Http\FormRequest;

/** A Time In / Time Out sent at the kiosk by ID number (the kiosk is let in by its signed link). */
class KioskAttendanceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'client_id' => ['required', 'uuid'],
            'id_number' => ['required', 'string', 'max:50'],
            // the schedule day (time slot) the kiosk was showing
            'slot' => ['required', 'string', 'max:20'],
            // how long ago it was submitted (kept on the kiosk while offline): not a time, as the kiosk's clock can be wrong
            'age_seconds' => ['required', 'integer', 'min:0', 'max:2592000'],
            'face_photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'agreed' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'id_number.required' => 'Enter your ID number.',
            'face_photo.required' => 'A photo is required.',
            'face_photo.max' => 'The captured photo may not be larger than 5 MB.',
            'agreed.accepted' => 'Confirm that you are at the activity before submitting your attendance.',
        ];
    }
}
