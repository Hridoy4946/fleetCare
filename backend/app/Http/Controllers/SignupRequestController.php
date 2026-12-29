<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\SignupRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Super Admin only: review sign-up requests. */
class SignupRequestController extends Controller
{
    private function authorizeSuperAdmin(): void
    {
        $user = auth()->user();
        abort_unless($user && $user->is_active && $user->role === User::ROLE_SUPER_ADMIN, 403);
    }

    public function index(): View
    {
        $this->authorizeSuperAdmin();

        return view('signup_requests.index', [
            'pending'  => SignupRequest::where('status', SignupRequest::STATUS_PENDING)->orderBy('created_at')->get(),
            'reviewed' => SignupRequest::where('status', '!=', SignupRequest::STATUS_PENDING)->orderByDesc('reviewed_at')->limit(25)->get(),
        ]);
    }

    public function approve(SignupRequest $signupRequest): RedirectResponse
    {
        $this->authorizeSuperAdmin();

        $error = DB::connection('mongodb')->transaction(function () use ($signupRequest): ?string {
            $current = SignupRequest::findOrFail($signupRequest->getKey());
            if ($current->status !== SignupRequest::STATUS_PENDING) {
                return 'This request has already been reviewed.';
            }
            if (User::where('email', $current->email)->exists()) {
                return 'An account with this email already exists. Reject this request.';
            }

            $user = User::create([
                'name'       => $current->name,
                'email'      => $current->email,
                'password'   => $current->password, // already hashed
                'role'       => $current->role,
                'department' => $current->department,
                'is_active'  => true,
            ]);

            // Link a driver profile the Fleet Manager created earlier with this email.
            if ($user->role === User::ROLE_DRIVER) {
                Driver::where('email', $user->email)->whereNull('user_id')->first()
                    ?->forceFill(['user_id' => (string) $user->getKey()])->save();
            }

            $current->update([
                'status'      => SignupRequest::STATUS_APPROVED,
                'reviewed_by' => (string) auth()->id(),
                'reviewed_at' => now(),
            ]);
            AuditLog::record('signup.approved', 'SignupRequest', (string) $current->getKey(), null, ['email' => $current->email, 'role' => $current->role]);

            return null;
        });

        return $error
            ? back()->withErrors(['signup' => $error])
            : back()->with('success', "Account created for {$signupRequest->email}.");
    }

    public function reject(Request $request, SignupRequest $signupRequest): RedirectResponse
    {
        $this->authorizeSuperAdmin();
        $reason = $request->validate(['rejection_reason' => 'nullable|string|max:300'])['rejection_reason'] ?? null;

        $changed = SignupRequest::where('_id', $signupRequest->getKey())
            ->where('status', SignupRequest::STATUS_PENDING)
            ->update([
                'status'           => SignupRequest::STATUS_REJECTED,
                'rejection_reason' => $reason,
                'reviewed_by'      => (string) auth()->id(),
                'reviewed_at'      => now(),
            ]);

        if (! $changed) {
            return back()->withErrors(['signup' => 'This request has already been reviewed.']);
        }
        AuditLog::record('signup.rejected', 'SignupRequest', (string) $signupRequest->getKey(), null, ['email' => $signupRequest->email, 'reason' => $reason]);

        return back()->with('success', "Request from {$signupRequest->email} rejected.");
    }
}
