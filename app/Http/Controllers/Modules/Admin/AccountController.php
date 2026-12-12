<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Admin\UpdateAccountPasswordRequest;
use App\Http\Requests\Modules\Admin\UpdateAccountRequest;
use App\Http\Resources\Modules\Admin\AccountResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Account Settings (administrators): their own email and password. */
class AccountController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('Admin/Account/Show', [
            'account' => AccountResource::one($request->user()),
        ]);
    }

    public function update(UpdateAccountRequest $request): RedirectResponse
    {
        $request->user()->update(['email' => $request->validated('email')]);

        return back()->with('success', 'Your email is saved.');
    }

    public function password(UpdateAccountPasswordRequest $request): RedirectResponse
    {
        $request->user()->update(['password' => $request->validated('password')]);

        return back()->with('success', 'Your password is changed.');
    }
}
