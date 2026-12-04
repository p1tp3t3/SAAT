<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Base of SAAT's resources: each one shapes a record the way the React pages (and the JSON endpoints)
 * receive it. one() / many() return plain arrays, so a page prop keeps its shape (no "data" wrapper).
 *
 *   'activity' => ActivityResource::one($activity),
 *   'activities' => ActivityResource::many($activities),
 *
 * Extra constructor arguments are passed through: ActivityResource::one($activity, ['qr_generated' => true]).
 */
abstract class Resource extends JsonResource
{
    /** The record as an array, or null when there is none. */
    public static function one(mixed $resource, mixed ...$arguments): ?array
    {
        return $resource === null ? null : (new static($resource, ...$arguments))->resolve(request());
    }

    /** Each record as an array, as a list. */
    public static function many(iterable $resources, mixed ...$arguments): array
    {
        return collect($resources)->map(fn ($resource) => (new static($resource, ...$arguments))->resolve(request()))->values()->all();
    }
}
