<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\User;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * The participant card of a check-in (the scan answer): name, email and initials.
 * card() also works without a user ("Unknown participant").
 *
 * @mixin User
 */
class ParticipantCardResource extends Resource
{
    public function __construct(?User $user)
    {
        parent::__construct($user);
    }

    public static function card(?User $user): array
    {
        return (new static($user))->resolve(request());
    }

    public function toArray(Request $request): array
    {
        $user = $this->resource;

        return [
            'id' => $user?->id,
            'name' => $user?->name ?? 'Unknown participant',
            'email' => $user?->email,
            'avatar_url' => null,
            'initials' => Present::initials($user?->name),
        ];
    }
}
