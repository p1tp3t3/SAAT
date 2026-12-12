<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AccountSetupRequest;
use App\Http\Resources\Modules\Shared\MyProfileResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The first sign-in's account setup (EnsureAccountIsSetUp sends new accounts here): the user adds their profile
 * picture and contact number, chooses their own password and confirms the information, then goes to their dashboard.
 * Their name is set by the administrator. After an administrator reset the password of an account already set up,
 * only a new password is asked (passwordOnly).
 */
class AccountSetupController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user->needsAccountSetup()) {
            return redirect()->route('dashboard');
        }

        $user->load('profile', 'program', 'currentEnrollment');

        return Inertia::render('Auth/AccountSetup', [
            'profile' => MyProfileResource::one($user),
            'passwordOnly' => $user->needsPasswordChangeOnly(),
        ]);
    }

    public function update(AccountSetupRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        if ($user->needsPasswordChangeOnly()) {
            $user->update(['password' => $validated['password'], 'already_updated_password' => true]);

            return redirect()->route('dashboard')->with('success', 'Your password is changed.');
        }

        DB::transaction(function () use ($user, $validated) {
            $user->profile()->updateOrCreate(['user_id' => $user->id], ['contact_number' => $validated['contact_number']]);
            $user->update([
                'password' => $validated['password'],
                'already_updated_profile' => true,
                'already_updated_password' => true,
            ]);
        });

        return redirect()->route('dashboard')->with('success', 'Your account is set up. Welcome!');
    }
}
