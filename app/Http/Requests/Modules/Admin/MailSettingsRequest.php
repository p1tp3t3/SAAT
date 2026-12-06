<?php

namespace App\Http\Requests\Modules\Admin;

use App\Support\MailSettings;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Email (SMTP) settings (Settings): the account (the server, host and port, stays the one in use) (username; password: empty keeps the one
 * there is, required when there is none) and the from address.
 */
class MailSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole('Administrator');
    }

    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:255'],
            'password' => [MailSettings::form()['has_password'] ? 'nullable' : 'required', 'string', 'max:255'],
            'from_address' => ['required', 'email', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['from_address' => 'from address'];
    }
}
