<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * DriverController
 *
 * Full CRUD for driver profiles. Each driver maps to a User account.
 */
class DriverController extends Controller
{
    /**
     * GET /drivers
     */
    public function index(Request $request): View
    {
        $query = Driver::query();

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('license_number', 'like', "%{$search}%")
                  ->orWhere('NID', 'like', "%{$search}%")
                  ->orWhere('employee_id', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $drivers  = $query->orderByDesc('created_at')->paginate(15)->withQueryString();
        $statuses = Driver::STATUSES;

        return view('drivers.index', compact('drivers', 'statuses'));
    }

    /**
     * GET /drivers/create
     */
    public function create(): View
    {
        $statuses = Driver::STATUSES;
        return view('drivers.create', compact('statuses'));
    }

    /**
     * POST /drivers
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            // User account fields
            'name'                     => 'required|string|max:150',
            'email'                    => 'required|email|unique:mongodb.users,email',
            'password'                 => 'required|string|min:8|confirmed',
            // Driver profile fields
            'employee_id'              => 'required|string|max:50|unique:mongodb.drivers,employee_id',
            'NID'                      => 'required|string|max:30|unique:mongodb.drivers,NID',
            'license_number'           => 'required|string|max:50|unique:mongodb.drivers,license_number',
            'license_class'            => 'required|in:A,B,C,D',
            'license_expiry'           => 'required|date',
            'medical_clearance_expiry' => 'required|date',
            'blood_group'              => 'nullable|string|max:5',
            'contact_phone'            => 'required|string|max:20',
            'emergency_contact_name'   => 'nullable|string|max:150',
            'emergency_contact_phone'  => 'nullable|string|max:20',
            'status'                   => 'required|in:' . implode(',', Driver::STATUSES),
        ]);

        // Create the linked user account
        $user = User::create([
            'name'     => $validated['name'],
            'email'    => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role'     => User::ROLE_DRIVER,
            'is_active'=> true,
        ]);

        // Create the driver profile
        $driver = Driver::create(array_merge(
            collect($validated)->except(['name', 'email', 'password', 'password_confirmation'])->toArray(),
            ['user_id' => (string) $user->getKey()]
        ));

        AuditLog::record('driver.created', 'Driver', (string) $driver->getKey(), null, $driver->toArray());

        return redirect()->route('drivers.show', $driver)
            ->with('success', "Driver profile created for {$user->name}.");
    }

    /**
     * GET /drivers/{driver}
     */
    public function show(Driver $driver): View
    {
        $recentTrips = $driver->trips()->orderByDesc('scheduled_time')->limit(5)->get();
        return view('drivers.show', compact('driver', 'recentTrips'));
    }

    /**
     * GET /drivers/{driver}/edit
     */
    public function edit(Driver $driver): View
    {
        $statuses = Driver::STATUSES;
        return view('drivers.edit', compact('driver', 'statuses'));
    }

    /**
     * PUT /drivers/{driver}
     */
    public function update(Request $request, Driver $driver): RedirectResponse
    {
        $validated = $request->validate([
            'license_number'           => 'required|string|max:50',
            'license_class'            => 'required|in:A,B,C,D',
            'license_expiry'           => 'required|date',
            'medical_clearance_expiry' => 'required|date',
            'blood_group'              => 'nullable|string|max:5',
            'contact_phone'            => 'required|string|max:20',
            'emergency_contact_name'   => 'nullable|string|max:150',
            'emergency_contact_phone'  => 'nullable|string|max:20',
            'status'                   => 'required|in:' . implode(',', Driver::STATUSES),
            'notes'                    => 'nullable|string|max:1000',
        ]);

        $before = $driver->toArray();
        $driver->update($validated);

        AuditLog::record('driver.updated', 'Driver', (string) $driver->getKey(), $before, $driver->fresh()->toArray());

        return redirect()->route('drivers.show', $driver)->with('success', 'Driver profile updated.');
    }

    /**
     * DELETE /drivers/{driver}
     */
    public function destroy(Driver $driver): RedirectResponse
    {
        $before = $driver->toArray();
        $driver->update(['status' => Driver::STATUS_RETIRED]);
        $driver->delete();

        AuditLog::record('driver.retired', 'Driver', (string) $driver->getKey(), $before, ['status' => 'Retired']);

        return redirect()->route('drivers.index')->with('success', 'Driver retired and removed from active roster.');
    }
}

