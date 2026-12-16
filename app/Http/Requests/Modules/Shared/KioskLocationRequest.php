<?php

namespace App\Http\Requests\Modules\Shared;

use Illuminate\Foundation\Http\FormRequest;

/** Where a kiosk's device is, sent by itself (it is let in by its signed link and its cookie). */
class KioskLocationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ];
    }
}
