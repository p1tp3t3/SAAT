<?php

namespace App\Http\Resources\Modules\Admin;

use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Models\Program;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * A program on its page: the program (ProgramResource), whether it is archived, when it was created and updated,
 * and whether it may be deleted (nothing linked to it).
 *
 * @mixin Program
 */
class ProgramDetailResource extends ProgramResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'archived' => $this->resource->isArchived(),
            'archived_on' => Present::date($this->archived_at),
            'created_on' => Present::date($this->created_at),
            'updated_on' => Present::date($this->updated_at),
            'deletable' => $this->resource->linkedRecordsCount() === 0,
        ];
    }
}
