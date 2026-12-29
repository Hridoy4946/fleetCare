<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SignupRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * AuthController
 *
 * Handles user login and logout for the FleetCare web portal.
 * Self sign-up only files a request; a Super Admin creates the account by approving it.
 */
class AuthController extends Controller
{
    /**
     * Show the login form.
     * GET /login
     */
    public function showLogin(): View
    {
        return view('auth.login');
    }

    /**
     * Authenticate the user.
     * POST /login
     */
    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        // Sign-up stores emails in lower case; older accounts keep their own spelling.
        if (! User::where('email', $credentials['email'])->exists()) {
            $credentials['email'] = strtolower($credentials['email']);
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => $this->failureMessage($credentials)]);
        }

        $request->session()->regenerate();

        // Role-based redirect after login
        $user = Auth::user();
        $intended = match ($user->role) {
            'driver'            => route('trips.index'),
            'client', 'internal_client' => route('bookings.index'),
            'maintenance_staff' => route('maintenance.index'),
            'finance'           => route('analytics.cost-per-km'),
            default             => route('dashboard'),
        };

        // Never restore an old fleet/admin intended URL for an internal client.
        if (in_array($user->role, ['internal_client', 'client'], true)) {
            return redirect()->route('bookings.index');
        }

        return redirect()->intended($intended);
    }

    /** Tell an applicant where their request stands, only if they know its password. */
    private function failureMessage(array $credentials): string
    {
        $default = 'These credentials do not match our records.';
        if (User::where('email', $credentials['email'])->exists()) {
            return $default;
        }

        $signup = SignupRequest::where('email', $credentials['email'])->orderByDesc('created_at')->first();
        if (! $signup || ! Hash::check($credentials['password'], $signup->password)) {
            return $default;
        }

        return match ($signup->status) {
            SignupRequest::STATUS_PENDING  => 'Your sign-up request is still waiting for Super Admin approval.',
            SignupRequest::STATUS_REJECTED => 'Your sign-up request was rejected'
                . ($signup->rejection_reason ? ": {$signup->rejection_reason}" : '') . '. You can sign up again.',
            default => $default,
        };
    }

    /**
     * Log the user out.
     * POST /logout
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'You have been logged out.');
    }
}
