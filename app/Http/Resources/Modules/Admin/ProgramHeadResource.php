<?php

namespace App\Http\Resources\Modules\Admin;

use App\Http\Resources\Resource;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * A program's head on the program page: who they are, their photo and (for administrators) a link to their profile.
 *
 * @mixin User
 */
class ProgramHeadResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'avatar_url' => $this->avatarUrl(),
            'profile_url' => $request->user()?->can('viewAdmin') ? route('admin.users.show', $this->resource) : null,
        ];
    }
}
