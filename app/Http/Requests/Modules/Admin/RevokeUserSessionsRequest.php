<?php

namespace App\Http\Requests\Modules\Admin;

use App\Models\User;
use App\Support\UserSessions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * An administrator signs a participant out of every device: the participant must have a session to revoke.
 */
class RevokeUserSessionsRequest extends FormRequest
{
    public function rules(): array
    {
        return [];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $user = $this->route('user');

                if (! $user instanceof User || ! UserSessions::limitedToOneDevice($user)) {
                    $validator->errors()->add('user', 'Only participant sessions are managed here.');
                } elseif (! UserSessions::hasActive($user)) {
                    $validator->errors()->add('user', "{$user->name} is not signed in on any device.");
                }
            },
        ];
    }
}
