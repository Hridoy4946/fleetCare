<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * AuthController
 *
 * Handles user login and logout for the FleetCare web portal.
 * Registration is admin-only; no self-registration is allowed.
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

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'These credentials do not match our records.']);
        }

        $request->session()->regenerate();

        // Role-based redirect after login
        $user = Auth::user();
        $intended = match ($user->role) {
            'driver'            => route('trips.dispatch'),
            'maintenance_staff' => route('maintenance.index'),
            'finance'           => route('analytics.cost-per-km'),
            default             => route('dashboard'),
        };

        return redirect()->intended($intended);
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

