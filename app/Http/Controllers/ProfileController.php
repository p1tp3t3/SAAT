<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Modules\Shared\StudentProfileController;
use App\Http\Requests\Profile\ProfilePhotoRequest;
use App\Models\Enrollment;
use App\Models\User;
use App\Support\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The student's profile: a view of their details; the only thing they change is their profile picture
 * (and their password, on the same page). Their other details are managed by the administrators.
 */
class ProfileController extends Controller
{
    private const DISK = 'local';

    public function show(Request $request): Response
    {
        $user = $request->user()->load('profile', 'program', 'currentEnrollment', 'enrollments.semester.schoolYear', 'enrollments.program');
        $student = $user->hasRole('Participant');

        return Inertia::render('Profile/Show', [
            // a student: their enrollments too (their check-ins are on the Attendance History page)
            'enrollments' => $student ? StudentProfileController::enrollmentHistory($user) : null,
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'avatar_url' => $user->avatarUrl(),
                'id_number' => $user->id_number,
                'contact_number' => $user->profile?->contact_number,
                'program' => $user->program?->program_name,
                'program_abbreviation' => $user->program?->abbreviation,
                'year_level' => Enrollment::yearLevelLabel($user->currentEnrollment?->year_level),
                'member_since' => Present::date($user->created_at, 'F d, Y'),
            ],
        ]);
    }

    /** API: a new profile picture (the old one is deleted). */
    public function updatePhoto(ProfilePhotoRequest $request): JsonResponse
    {
        $user = $request->user();
        $old = $user->avatarPath();

        // the file goes in profiles/; only its name is saved (on the profile)
        $path = $request->file('photo')->store(User::AVATAR_DIRECTORY, self::DISK);
        $user->profile()->updateOrCreate(['user_id' => $user->id], ['avatar' => basename($path)]);
        $user->unsetRelation('profile');
        if ($old) {
            Storage::disk(self::DISK)->delete($old);
        }

        return response()->json(['message' => 'Profile picture updated.', 'avatar_url' => $user->avatarUrl()]);
    }

    /** API: removes the profile picture. */
    public function destroyPhoto(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->profile?->avatar) {
            Storage::disk(self::DISK)->delete($user->avatarPath());
            $user->profile->update(['avatar' => null]);
        }

        return response()->json(['message' => 'Profile picture removed.', 'avatar_url' => null]);
    }

    /** A user's profile picture, for signed-in users (avatars in menus and lists). */
    public function photo(User $user): BinaryFileResponse
    {
        $path = $user->avatarPath();
        abort_unless($path && Storage::disk(self::DISK)->exists($path), 404);

        return response()->file(Storage::disk(self::DISK)->path($path), [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
