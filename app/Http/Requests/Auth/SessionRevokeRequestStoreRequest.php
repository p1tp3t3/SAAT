<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\ThrottlesRequest;
use App\Models\User;
use App\Support\UserSessions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A participant who could not sign in (their account is signed in on another device) asks an administrator to sign
 * that device out. The token came with the refused sign-in (so only someone with the right password can ask); the
 * account must still have a session to revoke.
 */
class SessionRevokeRequestStoreRequest extends FormRequest
{
    use ThrottlesRequest;

    private ?User $account = null;

    /** At most 3 asks in 10 minutes, per device (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [3, 600];
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $this->account = UserSessions::userFromToken($this->input('token'));

                if (! $this->account) {
                    $validator->errors()->add('token', 'This request has expired. Sign in again to ask the administrator.');
                } elseif (! UserSessions::hasActive($this->account)) {
                    // the other device signed out (or its session ended): nothing to revoke
                    $validator->errors()->add('token', 'Your account is no longer signed in on another device. You can sign in now.');
                }
            },
        ];
    }

    /** The account asking (after validation). */
    public function account(): User
    {
        return $this->account;
    }
}
