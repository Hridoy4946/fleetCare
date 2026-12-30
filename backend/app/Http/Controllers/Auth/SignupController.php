<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\SignupRequest;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use MongoDB\Driver\Exception\BulkWriteException;

/** Public sign-up: stores a request only. No account exists until a Super Admin approves it. */
class SignupController extends Controller
{
    private const PENDING_MESSAGE = 'A sign-up request for this email is already waiting for approval.';

    public function create(): View
    {
        return view('auth.signup', [
            'roles'       => SignupRequest::REQUESTABLE_ROLES,
            'departments'    => Vehicle::DEPARTMENTS,
            'licenseClasses' => Driver::LICENSE_CLASSES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'name'       => 'required|string|max:100',
            'email'      => 'required|email|max:150',
            'password'   => 'required|string|min:8|confirmed',
            'role'       => ['required', Rule::in(array_keys(SignupRequest::REQUESTABLE_ROLES))],
            'department' => ['exclude_if:role,'.User::ROLE_DRIVER, 'required', Rule::in(Vehicle::DEPARTMENTS)],
            'contact_phone'            => ['exclude_unless:role,'.User::ROLE_DRIVER, 'required', 'string', 'max:20'],
            'NID'                      => ['exclude_unless:role,'.User::ROLE_DRIVER, 'required', 'string', 'max:30'],
            'license_number'           => ['exclude_unless:role,'.User::ROLE_DRIVER, 'required', 'string', 'max:50'],
            'license_class'            => ['exclude_unless:role,'.User::ROLE_DRIVER, 'required', Rule::in(array_keys(Driver::LICENSE_CLASSES))],
            'license_expiry'           => ['exclude_unless:role,'.User::ROLE_DRIVER, 'required', 'date', 'after:today'],
            'medical_clearance_expiry' => ['exclude_unless:role,'.User::ROLE_DRIVER, 'required', 'date', 'after:today'],
        ], [], ['NID' => 'NID number']);
        $data['department'] ??= 'Operations';

        if (User::where('email', $data['email'])->exists()) {
            throw ValidationException::withMessages(['email' => 'An account with this email already exists. Please sign in.']);
        }
        if (SignupRequest::where('email', $data['email'])->where('status', SignupRequest::STATUS_PENDING)->exists()) {
            throw ValidationException::withMessages(['email' => self::PENDING_MESSAGE]);
        }

        if ($data['role'] === User::ROLE_DRIVER) {
            foreach (['NID' => 'NID number', 'license_number' => 'licence number'] as $field => $label) {
                // A profile the Fleet Manager made earlier for this same email is the applicant's own.
                $takenByDriver = Driver::withTrashed()->where($field, $data[$field])->get()
                    ->contains(fn (Driver $d) => $d->user_id || strtolower((string) $d->email) !== $data['email']);

                if ($takenByDriver || SignupRequest::where($field, $data[$field])->where('status', SignupRequest::STATUS_PENDING)->exists()) {
                    throw ValidationException::withMessages([$field => "This {$label} is already registered."]);
                }
            }
        }

        try {
            SignupRequest::create($data + ['status' => SignupRequest::STATUS_PENDING]);
        } catch (BulkWriteException $e) {
            // Two submissions at once: the unique index keeps only one.
            throw_unless(str_contains($e->getMessage(), 'E11000'), $e);
            throw ValidationException::withMessages(['email' => self::PENDING_MESSAGE]);
        }

        return redirect()->route('login')->with('success', 'Your request was sent to the Super Admin. You can sign in once it is approved.');
    }
}
