<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /** New accounts are active (the column's default, also on a model not yet reloaded). */
    protected $attributes = [
        'is_active' => true,
    ];

    protected $hidden = [
        'password',
        'remember_token',
        // a storage path: pages get avatarUrl() instead
        'avatar',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')->withTimestamps();
    }

    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /** The parts of a name. */
    public const NAME_PARTS = ['first_name', 'middle_name', 'last_name', 'suffix'];

    /** "Juan Santos Dela Cruz Jr.": the parts that are filled in, in order. */
    public static function fullName(?string $first, ?string $middle, ?string $last, ?string $suffix = null): string
    {
        return implode(' ', array_filter(array_map(fn ($part) => trim((string) $part), [$first, $middle, $last, $suffix]), fn ($part) => $part !== ''));
    }

    /**
     * first_name, middle_name, last_name and suffix: from the profile, else the name split in two (accounts made
     * before the name had parts).
     *
     * @return array{first_name: string, middle_name: string, last_name: string, suffix: string}
     */
    public function nameParts(): array
    {
        $profile = $this->profile;
        if ($profile && ($profile->first_name || $profile->last_name)) {
            return collect(self::NAME_PARTS)->mapWithKeys(fn ($part) => [$part => (string) $profile->{$part}])->all();
        }
        $words = preg_split('/\s+/', trim((string) $this->name), 2);

        return ['first_name' => $words[0] ?? '', 'middle_name' => '', 'last_name' => $words[1] ?? '', 'suffix' => ''];
    }

    /** Saves the name parts in the profile and the whole name on the account. */
    public function saveName(array $parts): void
    {
        $parts = collect(self::NAME_PARTS)->mapWithKeys(fn ($part) => [$part => filled($parts[$part] ?? null) ? trim($parts[$part]) : null])->all();
        $this->update(['name' => self::fullName($parts['first_name'], $parts['middle_name'], $parts['last_name'], $parts['suffix'])]);
        $this->profile()->updateOrCreate(['user_id' => $this->id], $parts);
        $this->unsetRelation('profile');
    }

    public function userProgram(): HasOne
    {
        return $this->hasOne(UserProgram::class);
    }

    /**
     * The user's program, reached through the user_program table.
     */
    public function program(): HasOneThrough
    {
        return $this->hasOneThrough(Program::class, UserProgram::class, 'user_id', 'id', 'id', 'program_id');
    }

    public function organizedActivities(): HasMany
    {
        return $this->hasMany(Activity::class, 'manager_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * The id of the user's program (null when none is assigned).
     */
    public function getProgramIdAttribute(): ?int
    {
        $programId = $this->relationLoaded('userProgram')
            ? $this->userProgram?->program_id
            : ($this->relationLoaded('program')
                ? $this->program?->id
                : $this->userProgram()->value('program_id'));

        return $programId === null ? null : (int) $programId;
    }

    public function hasRole(string|array $roles): bool
    {
        $roles = is_array($roles) ? $roles : explode('|', $roles);

        if ($this->relationLoaded('roles')) {
            return $this->roles->whereIn('name', $roles)->isNotEmpty();
        }

        return $this->roles()->whereIn('name', $roles)->exists();
    }

    public function addRole(Role|string $role): void
    {
        $role = $role instanceof Role ? $role : Role::where('name', $role)->firstOrFail();
        $this->roles()->syncWithoutDetaching([$role->id]);
        $this->unsetRelation('roles');
    }

    public function syncRoles(array $roles): void
    {
        $this->roles()->sync(Role::whereIn('name', $roles)->pluck('id')->all());
        $this->unsetRelation('roles');
    }

    public function primaryRoleName(): ?string
    {
        foreach (['Administrator', 'Activity Manager', 'Program Head', 'Participant'] as $role) {
            if ($this->hasRole($role)) {
                return $role;
            }
        }

        return $this->roles()->value('name');
    }

    public function setProgram(?int $programId): void
    {
        if ($programId === null) {
            $this->userProgram()->delete();
        } else {
            $this->userProgram()->updateOrCreate(['user_id' => $this->id], ['program_id' => $programId]);
        }

        $this->unsetRelation('userProgram');
        $this->unsetRelation('program');
    }

    public function scopeWithRole(Builder $query, string $role): Builder
    {
        return $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', $role));
    }

    /** Every semester the student was enrolled in, newest semester first (their previous programs and year levels). */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class)->orderByDesc(
            Semester::query()->select('start_date')->whereColumn('semesters.id', 'enrollments.semester_id')
        );
    }

    /** The enrollment in the current semester (their current year level); see Semester::current(). */
    public function currentEnrollment(): HasOne
    {
        return $this->hasOne(Enrollment::class)->where('semester_id', Semester::current()?->id);
    }

    /** The programs a Program Head monitors (they can hold several). */
    public function headedPrograms(): BelongsToMany
    {
        return $this->belongsToMany(Program::class, 'program_head_programs')->withTimestamps()->orderBy('abbreviation');
    }

    /** @return array<int, int> */
    public function headedProgramIds(): array
    {
        return $this->headedPrograms->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Creates and runs activities (their own): activity managers and program heads. */
    public function organizesActivities(): bool
    {
        return $this->hasRole(['Activity Manager', 'Program Head']);
    }

    /**
     * A program head (and not an administrator or activity manager): their activities are limited to the
     * programs they hold.
     */
    public function organizesForOwnProgramsOnly(): bool
    {
        return $this->hasRole('Program Head') && ! $this->hasRole(['Administrator', 'Activity Manager']);
    }

    /** @param  array<int, int>  $programIds */
    public function scopeInPrograms(Builder $query, array $programIds): Builder
    {
        return $query->whereHas('userProgram', fn (Builder $link) => $link->whereIn('program_id', $programIds));
    }

    public function scopeInProgram(Builder $query, ?int $programId): Builder
    {
        return $programId === null
            ? $query->whereDoesntHave('userProgram')
            : $query->whereHas('userProgram', fn (Builder $link) => $link->where('program_id', $programId));
    }

    /** The folder of profile pictures on the "local" disk (the database keeps only the file name). */
    public const AVATAR_DIRECTORY = 'avatars';

    /** The profile picture's path on the "local" disk, or null. */
    public function avatarPath(): ?string
    {
        return $this->avatar ? self::AVATAR_DIRECTORY.'/'.basename($this->avatar) : null;
    }

    /** The profile picture's URL (with its file name, so a new picture is not served from the browser cache), or null. */
    public function avatarUrl(): ?string
    {
        return $this->avatar ? route('users.photo', ['user' => $this->id, 'v' => $this->avatar]) : null;
    }

    /** What is linked to an account: an account with any of these is not deleted (it is deactivated instead). */
    public const LINKED_RECORDS = ['attendances', 'organizedActivities', 'enrollments'];

    /** Whether records are linked to the account (uses the *_count attributes when loaded with withCount). */
    public function hasLinkedRecords(): bool
    {
        foreach (self::LINKED_RECORDS as $relation) {
            $counted = $this->getAttribute(Str::snake($relation).'_count');
            if (($counted ?? $this->{$relation}()->count()) > 0) {
                return true;
            }
        }

        return false;
    }
}
