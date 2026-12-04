<?php

namespace App\Http\Resources\Modules\Admin;

use App\Http\Resources\Modules\Shared\RoleResource;
use App\Http\Resources\Modules\Shared\UserResource;
use App\Models\User;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * A user on their details page: the account (UserResource), roles with their descriptions,
 * and when it was created and last updated.
 *
 * @mixin User
 */
class UserDetailResource extends UserResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'roles' => RoleResource::many($this->roles),
            'joined' => Present::date($this->created_at, 'M d, Y \a\t H:i'),
            'updated' => Present::date($this->updated_at, 'M d, Y \a\t H:i'),
        ];
    }
}
