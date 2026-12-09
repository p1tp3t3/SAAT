<?php

namespace App\Http\Requests\Modules\Shared;

use App\Http\Requests\Concerns\ThrottlesRequest;
use App\Models\Activity;
use Illuminate\Foundation\Http\FormRequest;

/** A reusable activity: only its title (a new one, or a new title). Everything else is set in its schedules (ActivityRequest). */
class ActivitySeriesRequest extends FormRequest
{
    use ThrottlesRequest;

    /** At most 20 a minute, per user (ThrottlesRequest). */
    protected function rateLimit(): ?array
    {
        return [20, 60];
    }

    /** A new title: administrators, and the organizer who created it. */
    public function authorize(): bool
    {
        $series = $this->route('series');

        return ! $series instanceof Activity || $series->canBeManagedBy($this->user());
    }

    public function rules(): array
    {
        return ['title' => ['required', 'string', 'max:255']];
    }

    public function attributes(): array
    {
        return ['title' => 'activity title'];
    }
}
