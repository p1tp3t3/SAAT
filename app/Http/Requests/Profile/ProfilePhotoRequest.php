<?php

namespace App\Http\Requests\Profile;

use App\Http\Requests\Concerns\ThrottlesRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A new profile picture (cropped square in the browser): JPG, PNG or WebP, up to 5 MB.
 */
class ProfilePhotoRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 10 photo uploads a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [10, 60];
    }

    public function rules(): array
    {
        return [
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'photo.required' => 'Choose a photo.',
            'photo.image' => 'The profile picture must be an image.',
            'photo.max' => 'The profile picture may not be larger than 5 MB.',
        ];
    }
}
