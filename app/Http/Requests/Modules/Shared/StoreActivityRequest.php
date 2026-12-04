<?php

namespace App\Http\Requests\Modules\Shared;

use App\Http\Requests\Concerns\ThrottlesRequest;

class StoreActivityRequest extends ActivityRequest
{
    use ThrottlesRequest;

    /** At most 10 new activities a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [10, 60];
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'end_date' => ['required', 'date', 'after:start_date'],
            ...$this->ownProgramsRules(),
        ];
    }
}
