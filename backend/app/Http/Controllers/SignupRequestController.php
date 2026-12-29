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
            if (! array_key_exists($current->role, SignupRequest::REQUESTABLE_ROLES)) {
                return 'Only Driver and Client accounts can be approved here. Reject this request.';
            }

            // A driver needs a profile: the Fleet Manager's earlier one, or a new one from the request.
            $profile = null;
            if ($current->role === User::ROLE_DRIVER) {
                $profile = Driver::where('email', $current->email)->whereNull('user_id')->first();
                if (! $profile) {
                    if (! $current->license_number) {
                        return 'This request has no licence details. Reject it and ask them to sign up again.';
                    }
                    if (Driver::withTrashed()->where('NID', $current->NID)->exists()
                        || Driver::withTrashed()->where('license_number', $current->license_number)->exists()) {
                        return 'A driver with this NID or licence number already exists. Reject this request.';
                    }
                }
            }

            $user = User::create([
                'name'       => $current->name,
                'email'      => $current->email,
                'password'   => $current->password, // already hashed
                'role'       => $current->role,
                'department' => $current->department,
                'is_active'  => true,
            ]);

            if ($profile) {
                $profile->forceFill(['user_id' => (string) $user->getKey()])->save();
            } elseif ($user->role === User::ROLE_DRIVER) {
                $words = preg_split('/\s+/', trim($current->name));
                $last  = count($words) > 1 ? array_pop($words) : '';

                Driver::create([
                    'user_id'                  => (string) $user->getKey(),
                    'employee_id'              => 'EMP-DRV-'.strtoupper(substr((string) $user->getKey(), -6)),
                    'first_name'               => implode(' ', $words),
                    'last_name'                => $last,
                    'email'                    => $user->email,
                    'contact_phone'            => $current->contact_phone,
                    'NID'                      => $current->NID,
                    'license_number'           => $current->license_number,
                    'license_class'            => $current->license_class,
                    'license_expiry'           => $current->license_expiry,
                    'medical_clearance_expiry' => $current->medical_clearance_expiry,
                    'status'                   => Driver::STATUS_ACTIVE,
                ]);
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
