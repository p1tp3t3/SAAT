<?php

namespace App\Http\Requests\Modules\Shared\Report;

use App\Http\Requests\Concerns\ThrottlesRequest;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 10 settings saves a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [10, 60];
    }

    public function rules(): array
    {
        return [
            'max_participants_default' => ['integer', 'min:1', 'max:10000'],
            'email_notifications' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'max_participants_default' => 'default maximum participants',
        ];
    }
}
