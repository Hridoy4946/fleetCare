<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\DriverDocument;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * DriverController
 *
 * Feature 2: Driver License & Compliance Document Vault
 * Secure storage of driver records, license details, compliance status, and eligibility determination.
 */
class DriverController extends Controller
{
    /**
     * Display registry of all drivers with compliance indicators.
     * GET /drivers
     */
    public function index(Request $request): View
    {
        $query = Driver::inRegistry()->with('documents');

        if ($search = trim($request->input('search', ''))) {
            $tokens = array_values(array_filter(preg_split('/\s+/', $search) ?: []));
            $query->where(function ($q) use ($search, $tokens) {
                $q->where('first_name', 'like', "%{$search}%")
                  ->orWhere('last_name', 'like', "%{$search}%")
                  ->orWhere('license_number', 'like', "%{$search}%")
                  ->orWhere('NID', 'like', "%{$search}%")
                  ->orWhere('employee_id', 'like', "%{$search}%")
                  ->orWhere('contact_phone', 'like', "%{$search}%");

                // Support multi-word full-name searches such as "Mohammad Alam"
                if (count($tokens) >= 2) {
                    $q->orWhere(function ($nameQ) use ($tokens) {
                        foreach ($tokens as $token) {
                            $nameQ->where(function ($partQ) use ($token) {
                                $partQ->where('first_name', 'like', "%{$token}%")
                                      ->orWhere('last_name', 'like', "%{$token}%");
                            });
                        }
                    });
                }
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($licenseClass = $request->input('license_class')) {
            $query->where('license_class', $licenseClass);
        }

        $allDrivers = Driver::all();
        $stats = [
            'total'         => Driver::inRegistry()->count(),
            'active'        => $allDrivers->where('status', Driver::STATUS_ACTIVE)->count(),
            'compliant'     => $allDrivers->filter(fn ($d) => $d->compliance_status === 'Compliant')->count(),
            'expiring_soon' => $allDrivers->filter(fn ($d) => $d->compliance_status === 'Expiring Soon')->count(),
            'non_compliant' => $allDrivers->filter(fn ($d) => $d->compliance_status === 'Non-Compliant')->count(),
        ];

        // Compliance filter
        // Retired drivers are not part of the compliance figures.
        if ($compliance = $request->input('compliance')) {
            $query->whereNull('deleted_at');

            if ($compliance === 'Compliant') {
                $query->compliant();
            } elseif ($compliance === 'Non-Compliant') {
                $query->nonCompliant();
            } elseif ($compliance === 'Expiring Soon') {
                $query->whereIn('_id', $allDrivers->where('compliance_status', 'Expiring Soon')->modelKeys());
            }
        }

        $drivers = $query->orderByDesc('created_at')->paginate(12)->withQueryString();
        $licenseClasses = Driver::LICENSE_CLASSES;

        return view('drivers.index', compact('drivers', 'stats', 'licenseClasses'));
    }

    /**
     * Show registration form.
     * GET /drivers/create
     */
    public function create(): View
    {
        $statuses       = Driver::STATUSES;
        $licenseClasses = Driver::LICENSE_CLASSES;
        $bloodGroups    = Driver::BLOOD_GROUPS;

        return view('drivers.create', compact('statuses', 'licenseClasses', 'bloodGroups'));
    }

    /**
     * Store new driver profile.
     * POST /drivers
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employee_id'              => 'required|string|max:50|unique:mongodb.drivers,employee_id',
            'first_name'               => 'required|string|max:100',
            'last_name'                => 'required|string|max:100',
            'NID'                      => 'required|string|max:30|unique:mongodb.drivers,NID',
            'contact_phone'            => 'required|string|max:20',
            'email'                    => 'nullable|email|max:150',
            'blood_group'              => 'nullable|in:' . implode(',', Driver::BLOOD_GROUPS),
            'license_number'           => 'required|string|max:50|unique:mongodb.drivers,license_number',
            'license_class'            => 'required|in:' . implode(',', array_keys(Driver::LICENSE_CLASSES)),
            'license_expiry'           => 'required|date',
            'medical_clearance_expiry' => 'required|date',
            'emergency_contact_name'   => 'nullable|string|max:150',
            'emergency_contact_phone'  => 'nullable|string|max:20',
            'status'                   => 'required|in:' . implode(',', Driver::STATUSES),
            'notes'                    => 'nullable|string|max:1000',
        ]);

        $driver = Driver::create($validated);

        if (class_exists(AuditLog::class)) {
            AuditLog::record(
                action: 'driver.registered',
                entity: 'Driver',
                entityId: (string) $driver->getKey(),
                before: null,
                after: $driver->toArray()
            );
        }

        return redirect()->route('drivers.show', $driver)
            ->with('success', "Driver [{$driver->full_name}] registered successfully. You may now upload vault documents.");
    }

    /**
     * Show driver profile and Compliance Document Vault.
     * GET /drivers/{driver}
     */
    public function show(Driver $driver): View
    {
        $documents = $driver->documents()->orderByDesc('created_at')->get();
        $recentTrips = $driver->trips()->orderByDesc('scheduled_time')->limit(5)->get();
        $documentTypes = DriverDocument::DOCUMENT_TYPES;

        return view('drivers.show', compact('driver', 'documents', 'recentTrips', 'documentTypes'));
    }

    /**
     * Show edit form.
     * GET /drivers/{driver}/edit
     */
    public function edit(Driver $driver): View
    {
        $statuses       = Driver::STATUSES;
        $licenseClasses = Driver::LICENSE_CLASSES;
        $bloodGroups    = Driver::BLOOD_GROUPS;

        return view('drivers.edit', compact('driver', 'statuses', 'licenseClasses', 'bloodGroups'));
    }

    /**
     * Update driver profile.
     * PUT/PATCH /drivers/{driver}
     */
    public function update(Request $request, Driver $driver): RedirectResponse
    {
        $validated = $request->validate([
            'first_name'               => 'required|string|max:100',
            'last_name'                => 'required|string|max:100',
            'NID'                      => 'required|string|max:30|unique:mongodb.drivers,NID,' . $driver->getKey() . ',_id',
            'contact_phone'            => 'required|string|max:20',
            'email'                    => 'nullable|email|max:150',
            'blood_group'              => 'nullable|in:' . implode(',', Driver::BLOOD_GROUPS),
            'license_number'           => 'required|string|max:50|unique:mongodb.drivers,license_number,' . $driver->getKey() . ',_id',
            'license_class'            => 'required|in:' . implode(',', array_keys(Driver::LICENSE_CLASSES)),
            'license_expiry'           => 'required|date',
            'medical_clearance_expiry' => 'required|date',
            'emergency_contact_name'   => 'nullable|string|max:150',
            'emergency_contact_phone'  => 'nullable|string|max:20',
            'status'                   => 'required|in:' . implode(',', Driver::STATUSES),
            'notes'                    => 'nullable|string|max:1000',
        ]);

        $before = $driver->toArray();
        $driver->update($validated);

        if (class_exists(AuditLog::class)) {
            AuditLog::record(
                action: 'driver.updated',
                entity: 'Driver',
                entityId: (string) $driver->getKey(),
                before: $before,
                after: $driver->fresh()->toArray()
            );
        }

        return redirect()->route('drivers.show', $driver)
            ->with('success', "Driver profile for [{$driver->full_name}] updated.");
    }

    /**
     * Retire driver.
     * DELETE /drivers/{driver}
     */
    public function destroy(Driver $driver): RedirectResponse
    {
        $driver->update(['status' => Driver::STATUS_RETIRED]);
        $driver->delete();

        return redirect()->route('drivers.index')
            ->with('success', "Driver [{$driver->full_name}] has been retired.");
    }
}
