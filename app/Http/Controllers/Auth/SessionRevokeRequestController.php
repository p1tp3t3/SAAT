<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SessionRevokeRequestStoreRequest;
use App\Models\SessionRevokeRequest;
use App\Support\ActivityLog;
use App\Support\UserSessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/**
 * From the sign-in page: a participant whose account is signed in on another device asks an administrator to sign
 * that device out (one pending request per account).
 */
class SessionRevokeRequestController extends Controller
{
    public function store(SessionRevokeRequestStoreRequest $request): RedirectResponse
    {
        $account = $request->account();

        $ask = UserSessions::pendingRequest($account) ?? new SessionRevokeRequest(['user_id' => $account->id, 'status' => 'pending']);
        $ask->fill(['ip_address' => $request->ip(), 'user_agent' => Str::limit((string) $request->userAgent(), 250, '')])->save();
        $ask->touch();

        ActivityLog::record($account, 'sessions', 'session.revoke_requested', 'Asked the administrator to sign out their other device');

        return redirect()->route('login')->with('status', 'Your request was sent. Once the administrator signs your other device out, you can sign in here.');
    }
}
