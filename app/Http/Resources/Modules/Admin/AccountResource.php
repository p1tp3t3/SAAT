<?php

namespace App\Http\Resources\Modules\Admin;

use App\Http\Resources\Resource;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The administrator's own account on Account Settings: the email (the form's value).
 *
 * @mixin User
 */
class AccountResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'email' => $this->email,
        ];
    }
}
