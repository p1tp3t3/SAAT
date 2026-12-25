<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a user's reports cover (Reports - Summary, Attendance and Activities):
 * - administrators: everything;
 * - activity organizers: the activities they organize;
 * - program heads: the activities they created (only their creator sees an activity's attendance:
 *   Activity::attendanceSeenBy), and only their programs' students.
 * The analytics services also take a bare organizer id (as before): ReportScope::of() turns it into one.
 */
final class ReportScope
{
    /**
     * @param  array<int, int>|null  $programIds
     */
    public function __construct(public readonly ?int $organizerId = null, public readonly ?array $programIds = null) {}

    public static function for(User $user): self
    {
        if ($user->hasRole('Administrator')) {
            return new self;
        }
        if (! $user->hasRole('Activity Organizer') && $user->hasRole('Program Head')) {
            return new self($user->id, $user->headedPrograms->pluck('id')->map(fn ($id) => (int) $id)->all());
        }

        return new self($user->id);
    }

    /** The scope from an organizer id (null: everything) or a scope. */
    public static function of(self|int|null $scope): self
    {
        return $scope instanceof self ? $scope : new self($scope);
    }

    /** Everything (an administrator's). */
    public function all(): bool
    {
        return $this->organizerId === null && $this->programIds === null;
    }

    /** Narrows a query of activity schedules to the scope's. */
    public function activities(Builder $query): Builder
    {
        return $query->when($this->organizerId !== null, fn (Builder $activities) => $activities->organizedBy($this->organizerId));
    }

    /** Narrows a query of users to the scope's students. */
    public function students(Builder $query): Builder
    {
        return $query->when($this->programIds !== null, fn (Builder $users) => $users->inPrograms($this->programIds));
    }
}
