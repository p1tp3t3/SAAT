<?php

namespace App\Models;

use App\Services\EnrollmentService;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\RoutesNotifications;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /**
     * RoutesNotifications: the emails Laravel sends (password reset, email verification). The header bell's
     * notifications are SAAT's own notifications table (notifications()).
     *
     * @use HasFactory<UserFactory>
     */
    use HasFactory, RoutesNotifications;

    protected $fillable = [
        'email',
        'id_number',
        'password',
        'activate',
        'color',
        'already_updated_profile',
        'already_updated_password',
    ];

    /** The colour of each staff role (a staff account's own colour starts as its role's: User::suggestedColor). */
    public const ROLE_COLORS = [
        'Administrator' => '#2563eb',
        'Activity Organizer' => '#dc2626',
    ];

    /** Program heads each get one of these (the first not taken by another program head). */
    public const PROGRAM_HEAD_COLORS = ['#7c3aed', '#16a34a', '#ea580c', '#0891b2', '#db2777', '#ca8a04', '#4f46e5', '#0d9488', '#9333ea', '#65a30d'];

    /** Fallback colour of an account without one. */
    public const DEFAULT_COLOR = '#64748b';

    /** The name is kept in its parts on the profile: it comes with the account. */
    protected $with = ['profile'];

    /** The full name (put together from the profile) is part of the account's array/JSON form. */
    protected $appends = ['name'];

    /** New accounts are active (the column's default, also on a model not yet reloaded). */
    protected $attributes = [
        'activate' => true,
    ];

    protected $hidden = [
        'password',
        'remember_token',
        // loaded for the name; its details (contact number, picture) are not sent with every account
        'profile',
    ];

    protected function casts(): array
    {
        return [
            'activate' => 'boolean',
            'already_updated_profile' => 'boolean',
            'already_updated_password' => 'boolean',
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

    /**
     * The password a new account starts with, and an administrator resets one to: "{ID number}-{LAST NAME}", the last name
     * in capitals without spaces (2026-10001-DELACRUZ). The account changes it at its next sign-in (needsAccountSetup).
     */
    public function resetPassword(): string
    {
        return $this->id_number.'-'.Str::upper(preg_replace('/\s+/u', '', (string) $this->profile?->last_name));
    }

    /** The ID number is kept in capitals (emp-0001: EMP-0001), without spaces around it. */
    protected function idNumber(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => filled($value) ? Str::upper(trim($value)) : null);
    }

    /** Whether the account only has to choose a new password (its profile was set up before; its password was reset). */
    public function needsPasswordChangeOnly(): bool
    {
        return $this->needsAccountSetup() && $this->already_updated_profile;
    }

    /** The parts of a name. */
    public const NAME_PARTS = ['first_name', 'middle_name', 'last_name', 'suffix'];

    /** "Juan Santos Dela Cruz Jr.": the parts that are filled in, in order. */
    public static function fullName(?string $first, ?string $middle, ?string $last, ?string $suffix = null): string
    {
        return implode(' ', array_filter(array_map(fn ($part) => trim((string) $part), [$first, $middle, $last, $suffix]), fn ($part) => $part !== ''));
    }

    /**
     * first_name, middle_name, last_name and suffix, from the profile.
     *
     * @return array{first_name: string, middle_name: string, last_name: string, suffix: string}
     */
    public function nameParts(): array
    {
        return collect(self::NAME_PARTS)->mapWithKeys(fn ($part) => [$part => (string) $this->profile?->{$part}])->all();
    }

    /** The full name ("Juan Santos Dela Cruz Jr."), put together from the profile's name parts (no column of its own). */
    protected function name(): Attribute
    {
        return Attribute::get(function () {
            $parts = $this->nameParts();

            return self::fullName($parts['first_name'], $parts['middle_name'], $parts['last_name'], $parts['suffix']);
        });
    }

    /** Sorts by name: first name, then last name (the order the full name reads in). */
    public function scopeOrderByName(Builder $query): Builder
    {
        $part = fn (string $column) => Profile::select($column)->whereColumn('profiles.user_id', 'users.id')->limit(1);

        return $query->orderBy($part('first_name'))->orderBy($part('last_name'));
    }

    /** Users whose name (any of its parts) or email contains $search. */
    public function scopeWhereNameOrEmailLike(Builder $query, string $search): Builder
    {
        return $query->where(fn (Builder $match) => $match
            ->where('email', 'like', "%{$search}%")
            ->orWhereHas('profile', fn (Builder $profile) => $profile->where(fn (Builder $name) => collect(self::NAME_PARTS)
                ->each(fn ($part) => $name->orWhere($part, 'like', "%{$search}%")))));
    }

    /** Saves the name parts in the profile (the full name is put together from them). */
    public function saveName(array $parts): void
    {
        $parts = collect(self::NAME_PARTS)->mapWithKeys(fn ($part) => [$part => filled($parts[$part] ?? null) ? trim($parts[$part]) : null])->all();
        $this->profile()->updateOrCreate(['user_id' => $this->id], $parts);
        $this->unsetRelation('profile');
    }

    /** Their newest enrollment (of the latest semester they were enrolled in): their program now. */
    public function latestEnrollment(): HasOne
    {
        return $this->hasOne(Enrollment::class)->where('enrollments.id', Enrollment::newestId());
    }

    /** Their program now: the one of their newest enrollment. */
    public function program(): HasOneThrough
    {
        return $this->hasOneThrough(Program::class, Enrollment::class, 'user_id', 'id', 'id', 'program_id')->where('enrollments.id', Enrollment::newestId());
    }

    /** The activities they created. */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class, 'organizer_id');
    }

    /** The schedules of the activities they created. */
    public function organizedActivities(): HasManyThrough
    {
        return $this->hasManyThrough(ActivitySchedule::class, Activity::class, 'organizer_id', 'activity_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * Sees attendance (counts, logs, check-in photos): activity organizers and program heads, not administrators (system
     * administrators). Of which activities: Activity::attendanceSeenBy.
     */
    public function seesAttendance(): bool
    {
        return $this->hasRole(['Activity Organizer', 'Program Head']);
    }

    /** Their header bell's notifications (App\Support\Notifications). */
    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function unreadNotifications(): HasMany
    {
        return $this->notifications()->whereNull('read_at');
    }

    /** The report filters they saved (Generate Report). */
    public function reportFilters(): HasMany
    {
        return $this->hasMany(ReportFilter::class);
    }

    /**
     * The id of the user's program (null when none is assigned).
     */
    public function getProgramIdAttribute(): ?int
    {
        $programId = $this->relationLoaded('latestEnrollment')
            ? $this->latestEnrollment?->program_id
            : ($this->relationLoaded('program')
                ? $this->program?->id
                : $this->latestEnrollment()->value('program_id'));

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

    /**
     * The colour a new staff account of this role gets: administrators blue, activity organizers red, a program head
     * the first program-head colour no other program head has (null for students).
     */
    public static function suggestedColor(?string $role, ?int $exceptUserId = null): ?string
    {
        if (isset(self::ROLE_COLORS[$role])) {
            return self::ROLE_COLORS[$role];
        }
        if ($role !== 'Program Head') {
            return null;
        }

        $taken = self::query()->withRole('Program Head')->whereNotNull('color')
            ->when($exceptUserId, fn ($query) => $query->whereKeyNot($exceptUserId))
            ->pluck('color')->map(fn ($color) => strtolower($color))->all();

        return collect(self::PROGRAM_HEAD_COLORS)->first(fn ($color) => ! in_array($color, $taken, true))
            ?? self::PROGRAM_HEAD_COLORS[count($taken) % count(self::PROGRAM_HEAD_COLORS)];
    }

    /** The account's colour (its role's when it has none of its own): the colour of its activities on the calendar. */
    public function displayColor(): string
    {
        return $this->color ?: (self::ROLE_COLORS[$this->primaryRoleName()] ?? self::DEFAULT_COLOR);
    }

    public function primaryRoleName(): ?string
    {
        foreach (['Administrator', 'Activity Organizer', 'Program Head', 'Student'] as $role) {
            if ($this->hasRole($role)) {
                return $role;
            }
        }

        return $this->roles()->value('name');
    }

    /** Enrolls them in this program in the current semester (keeping their year level); null changes nothing. */
    public function setProgram(?int $programId): void
    {
        if ($programId !== null) {
            app(EnrollmentService::class)->enrollCurrent($this, $programId, $this->currentEnrollment()->value('year_level'));
        }
    }

    /** Their program changed: it is read again. */
    public function forgetProgram(): void
    {
        $this->unsetRelation('latestEnrollment');
        $this->unsetRelation('program');
        $this->unsetRelation('currentEnrollment');
        $this->unsetRelation('enrollments');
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
        )->orderByDesc('enrollments.id'); // a student who shifted: the newest one of a semester first
    }

    /**
     * Their program and year level in a semester (Semester::periods), or null when they were not a student yet, or no longer:
     * past activities keep the students they had. For a list, load latestEnrollment and enrollments beforehand.
     * - the current semester (and days to come): their program now, and the year level they are enrolled in
     * - a past one: their enrollment in it; without one, the program of the enrollment before it (unless they dropped or
     *   graduated), or of their first one when their account is from then
     * - no enrollments at all: their program now
     * section_id: their section in that semester (enrollments.program_section_id), only with the year level of an enrollment in it.
     *
     * @return array{program_id: ?int, year_level: ?int, section_id: ?int}|null
     */
    public function standingIn(?int $semesterId): ?array
    {
        $periods = collect(Semester::periods());
        $own = $this->enrollments->firstWhere('semester_id', $semesterId);

        if ($semesterId === null || $semesterId === $periods->last()['id'] || $this->enrollments->isEmpty()) {
            return ['program_id' => $this->program_id, 'year_level' => $own?->year_level, 'section_id' => $own?->sectionId()];
        }
        if ($own) {
            return ['program_id' => (int) $own->program_id, 'year_level' => $own->year_level, 'section_id' => $own->sectionId()];
        }

        // newest first: the latest of the semesters before it
        $before = $this->enrollments->whereIn('semester_id', $periods->takeUntil(fn (array $period) => $period['id'] === $semesterId)->pluck('id'))->first();
        if ($before) {
            return $before->status === 'enrolled' ? ['program_id' => (int) $before->program_id, 'year_level' => null, 'section_id' => null] : null;
        }

        return $this->created_at?->toDateString() <= $periods->firstWhere('id', $semesterId)['to']
            ? ['program_id' => (int) $this->enrollments->last()->program_id, 'year_level' => null, 'section_id' => null]
            : null;
    }

    /** The enrollment in the current semester (their current year level); see Semester::current(). */
    public function currentEnrollment(): HasOne
    {
        // (the newest one, when they shifted in it)
        return $this->hasOne(Enrollment::class)->ofMany(['id' => 'max'], fn ($enrollments) => $enrollments->where('semester_id', Semester::current()?->id));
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

    /**
     * Whether the account still has to check its profile or choose its own password (the first sign-in's setup).
     * The administrator and the activity organizer never do (system accounts, without a student or staff profile).
     */
    public function needsAccountSetup(): bool
    {
        if ($this->hasRole(['Administrator', 'Activity Organizer'])) {
            return false;
        }

        return ! $this->already_updated_profile || ! $this->already_updated_password;
    }

    /**
     * Whether the account has its own page under Users (View): students and program heads. The administrator and
     * the activity organizer do not: the system has one of each.
     */
    public function hasAccountPage(): bool
    {
        return ! $this->hasRole(['Administrator', 'Activity Organizer']);
    }

    /** Creates and runs activities (their own): activity organizers and program heads. */
    public function organizesActivities(): bool
    {
        return $this->hasRole(['Activity Organizer', 'Program Head']);
    }

    /**
     * A program head (and not an administrator or activity organizer): their activities are limited to the
     * programs they hold.
     */
    public function organizesForOwnProgramsOnly(): bool
    {
        return $this->hasRole('Program Head') && ! $this->hasRole(['Administrator', 'Activity Organizer']);
    }

    /** @param  array<int, int>  $programIds */
    public function scopeInPrograms(Builder $query, array $programIds): Builder
    {
        return $query->whereHas('latestEnrollment', fn (Builder $link) => $link->whereIn('program_id', $programIds));
    }

    public function scopeInProgram(Builder $query, ?int $programId): Builder
    {
        return $programId === null
            ? $query->whereDoesntHave('latestEnrollment')
            : $query->whereHas('latestEnrollment', fn (Builder $link) => $link->where('program_id', $programId));
    }

    /** The folder of profile pictures on the "local" disk (the database keeps only the file name). */
    public const AVATAR_DIRECTORY = 'profiles';

    /** Where they were before (migrate:adopt-clean moves them). */
    public const OLD_AVATAR_DIRECTORY = 'avatars';

    /** The profile picture's path on the "local" disk, or null. */
    public function avatarPath(): ?string
    {
        if (! $this->profile?->avatar) {
            return null;
        }
        $filename = basename($this->profile->avatar);
        $path = self::AVATAR_DIRECTORY.'/'.$filename;
        $old = self::OLD_AVATAR_DIRECTORY.'/'.$filename;

        return ! Storage::disk('local')->exists($path) && Storage::disk('local')->exists($old) ? $old : $path;
    }

    /** The profile picture's URL (with its file name, so a new picture is not served from the browser cache), or null. */
    public function avatarUrl(): ?string
    {
        return $this->profile?->avatar ? route('users.photo', ['user' => $this->id, 'v' => $this->profile->avatar]) : null;
    }

    /** What is linked to an account: an account with any of these is not deleted (it is deactivated instead). */
    public const LINKED_RECORDS = ['attendances', 'activities', 'enrollments'];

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
