<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

abstract class Controller
{
    /**
     * A successful create / update / delete.
     * Requests from the frontend services (axios, Accept: application/json) get JSON; the message is also
     * flashed so the page shows it when it reloads its data. Other requests get the redirect with the message.
     */
    protected function done(RedirectResponse $redirect, string $message, array $data = [], int $status = 200): RedirectResponse|JsonResponse
    {
        if (request()->expectsJson()) {
            session()->flash('success', $message);

            return response()->json(['message' => $message, ...$data], $status);
        }

        return $redirect->with('success', $message);
    }

    /**
     * An action that was refused (e.g. deleting a program that is in use).
     */
    protected function failed(string $message, int $status = 422): RedirectResponse|JsonResponse
    {
        if (request()->expectsJson()) {
            return response()->json(['message' => $message], $status);
        }

        return back()->with('error', $message);
    }
}
