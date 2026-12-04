<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Role;
use Illuminate\Http\Request;

/**
 * A role: id, name and display name, with its description when asked for (role pickers).
 *
 * @mixin Role
 */
class RoleResource extends Resource
{
    public function __construct(Role $role, private bool $withDescription = true)
    {
        parent::__construct($role);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'display_name' => $this->display_name,
            ...($this->withDescription ? ['description' => $this->description] : []),
        ];
    }
}
