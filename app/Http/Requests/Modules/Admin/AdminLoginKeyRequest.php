<?php

namespace App\Http\Requests\Modules\Admin;

use App\Support\AdminLogin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A new key for the administrators' sign-in page (Settings): the current key first (when there is one), then the new
 * one twice. It goes in the address: 8 to 128 letters, numbers, - or _.
 */
class AdminLoginKeyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole('Administrator');
    }

    public function rules(): array
    {
        return [
            'current_password' => [AdminLogin::configured() ? 'required' : 'nullable', 'string'],
            'password' => ['required', 'string', 'regex:'.AdminLogin::KEY_PATTERN, 'confirmed'],
        ];
    }

    public function messages(): array
    {
        return ['password.regex' => 'Use 8 to 128 letters, numbers, - or _ (it goes in the address).'];
    }

    public function attributes(): array
    {
        return ['current_password' => 'current key', 'password' => 'new key'];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (AdminLogin::configured() && ! AdminLogin::check((string) $this->input('current_password'))) {
                $validator->errors()->add('current_password', 'The current key is not correct.');
            }
        }];
    }
}
