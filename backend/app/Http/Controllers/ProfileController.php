<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Show the authenticated user's account details.
     * GET /profile
     */
    public function show(Request $request): View
    {
        $user = $request->user();
        $driverProfile = null;

        if ($user->role === 'driver') {
            $driverProfile = $user->driverProfile;
        }

        return view('profile.show', compact('user', 'driverProfile'));
    }

    /**
     * Update the authenticated user's basic profile details (name, department).
     * PATCH /profile
     */
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name'       => 'required|string|max:120',
            'department' => 'nullable|string|max:120',
        ]);

        $before = $user->only(['name', 'department']);
        $user->fill($validated)->save();

        AuditLog::record(
            action:   'user.profile_updated',
            entity:   'User',
            entityId: (string) $user->getKey(),
            before:   $before,
            after:    $user->only(['name', 'department']),
        );

        return back()->with('success', 'Account details updated successfully.');
    }

    /**
     * Update the authenticated user's password.
     * PUT /profile/password
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => 'required|string',
            'password'         => ['required', 'confirmed', Password::min(8)],
        ]);

        if (! Hash::check($validated['current_password'], (string) $user->password)) {
            return back()->withErrors(['current_password' => 'Your current password is incorrect.']);
        }

        $user->password = $validated['password'];
        $user->save();

        AuditLog::record(
            action:   'user.password_changed',
            entity:   'User',
            entityId: (string) $user->getKey(),
            before:   null,
            after:    ['changed' => true],
        );

        return back()->with('success', 'Password changed successfully.');
    }
}
