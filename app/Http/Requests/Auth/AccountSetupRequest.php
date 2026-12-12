<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/**
 * The first sign-in's account setup: a profile picture (uploaded on the page beforehand) and a contact number, a
 * password of their own (not the one they were given), and their agreement to the Terms and Conditions.
 */
class AccountSetupRequest extends FormRequest
{
    public function rules(): array
    {
        // after a password reset (the profile was set up before): only the new password
        if ($this->user()->needsPasswordChangeOnly()) {
            return ['password' => ['required', 'confirmed', Password::defaults()]];
        }

        return [
            // digits only, e.g. 09171234567
            'contact_number' => ['required', 'string', 'regex:/^[0-9]{7,15}$/'],
            'password' => ['required', 'confirmed', Password::defaults()],
            // the Terms and Conditions (a modal on the page)
            'terms_accepted' => ['accepted'],
        ];
    }

    /** A profile picture is needed, and the new password must not be the one they were given. */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->user()->needsPasswordChangeOnly() && ! $this->user()->profile?->avatar) {
                    $validator->errors()->add('photo', 'Add a profile picture.');
                }
                if (! $validator->errors()->has('password') && Hash::check((string) $this->input('password'), $this->user()->password)) {
                    $validator->errors()->add('password', 'Choose a new password, not the one you were given.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'contact_number.regex' => 'Enter your contact number using digits only (7 to 15 digits, e.g. 09171234567).',
            'terms_accepted.accepted' => 'Read and agree to the Terms and Conditions.',
        ];
    }

    public function attributes(): array
    {
        return ['contact_number' => 'contact number'];
    }
}
