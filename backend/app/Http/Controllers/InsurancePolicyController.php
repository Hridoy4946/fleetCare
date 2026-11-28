<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\InsurancePolicy;
use App\Models\Vehicle;
use App\Services\InsuranceExpiryService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Feature 15 — Insurance Policy & Expiry Notification Pipeline
 *
 * Manages the insurance_policies collection: CRUD + renewal workflow.
 * Write actions are guarded by the [fleet.operations] middleware.
 * GET/read actions are accessible to all authenticated staff (including finance/super_admin).
 */
class InsurancePolicyController extends Controller
{
    public function __construct(private InsuranceExpiryService $expiryService) {}

    // -----------------------------------------------------------------------
    // Index — list all policies, grouped/filtered
    // -----------------------------------------------------------------------
    public function index(Request $request)
    {
        $query = InsurancePolicy::with('vehicle')->orderByDesc('expiry_date');

        if ($type = $request->input('policy_type')) {
            $query->where('policy_type', $type);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($vehicleId = $request->input('vehicle_id')) {
            $query->where('vehicle_id', $vehicleId);
        }

        $policies  = $query->paginate(20)->withQueryString();
        $vehicles  = Vehicle::where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)
                            ->orderBy('plate_number')->get(['_id', 'plate_number']);
        $types     = InsurancePolicy::POLICY_TYPES;
        $statuses  = InsurancePolicy::STATUSES;

        return view('insurance.index', compact('policies', 'vehicles', 'types', 'statuses'));
    }

    // -----------------------------------------------------------------------
    // Create form
    // -----------------------------------------------------------------------
    public function create()
    {
        $vehicles = Vehicle::where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)
                           ->orderBy('plate_number')->get(['_id', 'plate_number']);
        $types    = InsurancePolicy::POLICY_TYPES;
        $statuses = InsurancePolicy::STATUSES;

        return view('insurance.create', compact('vehicles', 'types', 'statuses'));
    }

    // -----------------------------------------------------------------------
    // Store — create new policy
    // -----------------------------------------------------------------------
    public function store(Request $request)
    {
        $data = $request->validate([
            'vehicle_id'       => 'required|string',
            'policy_type'      => 'required|in:'.implode(',', InsurancePolicy::POLICY_TYPES),
            'policy_number'    => 'nullable|string|max:100',
            'provider'         => 'nullable|string|max:200',
            'issue_date'       => 'nullable|date_format:Y-m-d',
            'expiry_date'      => 'required|date_format:Y-m-d|after:issue_date',
            'coverage_amount'  => 'nullable|numeric|min:0',
            'premium_amount'   => 'nullable|numeric|min:0',
            'status'           => 'sometimes|in:'.implode(',', InsurancePolicy::STATUSES),
            'notes'            => 'nullable|string|max:1000',
        ]);

        // Confirm vehicle exists
        $vehicle = Vehicle::findOrFail($data['vehicle_id']);

        $data['status'] = $data['status'] ?? InsurancePolicy::STATUS_ACTIVE;

        $policy = InsurancePolicy::create($data);

        // Keep vehicle.insurance_expiry in sync for Insurance Policy type
        if ($policy->policy_type === InsurancePolicy::TYPE_INSURANCE) {
            $this->expiryService->syncVehicleInsuranceExpiry($vehicle);
        }

        AuditLog::record(
            action:   'insurance_policy.created',
            entity:   'InsurancePolicy',
            entityId: (string) $policy->getKey(),
            before:   null,
            after:    $data,
        );

        return redirect()->route('insurance.show', $policy)
                         ->with('success', 'Insurance policy created successfully.');
    }

    // -----------------------------------------------------------------------
    // Show — policy details + history
    // -----------------------------------------------------------------------
    public function show(InsurancePolicy $policy)
    {
        $policy->load('vehicle');
        $history = InsurancePolicy::where('renewed_from_id', (string) $policy->getKey())->get();

        return view('insurance.show', compact('policy', 'history'));
    }

    // -----------------------------------------------------------------------
    // Edit form
    // -----------------------------------------------------------------------
    public function edit(InsurancePolicy $policy)
    {
        $vehicles = Vehicle::where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)
                           ->orderBy('plate_number')->get(['_id', 'plate_number']);
        $types    = InsurancePolicy::POLICY_TYPES;
        $statuses = InsurancePolicy::STATUSES;

        return view('insurance.edit', compact('policy', 'vehicles', 'types', 'statuses'));
    }

    // -----------------------------------------------------------------------
    // Update
    // -----------------------------------------------------------------------
    public function update(Request $request, InsurancePolicy $policy)
    {
        $data = $request->validate([
            'policy_number'   => 'nullable|string|max:100',
            'provider'        => 'nullable|string|max:200',
            'issue_date'      => 'nullable|date_format:Y-m-d',
            'expiry_date'     => 'required|date_format:Y-m-d',
            'coverage_amount' => 'nullable|numeric|min:0',
            'premium_amount'  => 'nullable|numeric|min:0',
            'status'          => 'required|in:'.implode(',', InsurancePolicy::STATUSES),
            'notes'           => 'nullable|string|max:1000',
        ]);

        $before = $policy->only(array_keys($data));
        $policy->fill($data)->save();

        if ($policy->policy_type === InsurancePolicy::TYPE_INSURANCE && $policy->vehicle) {
            $this->expiryService->syncVehicleInsuranceExpiry($policy->vehicle);
        }

        AuditLog::record(
            action:   'insurance_policy.updated',
            entity:   'InsurancePolicy',
            entityId: (string) $policy->getKey(),
            before:   $before,
            after:    $data,
        );

        return redirect()->route('insurance.show', $policy)
                         ->with('success', 'Policy updated successfully.');
    }

    // -----------------------------------------------------------------------
    // Destroy
    // -----------------------------------------------------------------------
    public function destroy(InsurancePolicy $policy)
    {
        $before = $policy->toArray();
        $policy->delete();

        AuditLog::record(
            action:   'insurance_policy.deleted',
            entity:   'InsurancePolicy',
            entityId: (string) $before['_id'] ?? 'unknown',
            before:   $before,
            after:    null,
        );

        return redirect()->route('insurance.index')
                         ->with('success', 'Policy deleted.');
    }

    // -----------------------------------------------------------------------
    // Renew form — show pre-filled renewal form
    // -----------------------------------------------------------------------
    public function renewForm(InsurancePolicy $policy)
    {
        $policy->load('vehicle');
        return view('insurance.renew', compact('policy'));
    }

    // -----------------------------------------------------------------------
    // Renew — create successor policy, mark current as 'Renewed'
    // -----------------------------------------------------------------------
    public function renew(Request $request, InsurancePolicy $policy)
    {
        $data = $request->validate([
            'policy_number'   => 'nullable|string|max:100',
            'provider'        => 'nullable|string|max:200',
            'issue_date'      => 'required|date_format:Y-m-d',
            'expiry_date'     => 'required|date_format:Y-m-d|after:issue_date',
            'coverage_amount' => 'nullable|numeric|min:0',
            'premium_amount'  => 'nullable|numeric|min:0',
            'notes'           => 'nullable|string|max:1000',
        ]);

        $newPolicy = InsurancePolicy::create([
            ...$data,
            'vehicle_id'      => $policy->vehicle_id,
            'policy_type'     => $policy->policy_type,
            'status'          => InsurancePolicy::STATUS_ACTIVE,
            'renewed_from_id' => (string) $policy->getKey(),
            'notified_windows' => [],
        ]);

        // Mark old policy as Renewed
        $policy->status = InsurancePolicy::STATUS_RENEWED;
        $policy->save();

        // Sync vehicle.insurance_expiry
        if ($newPolicy->policy_type === InsurancePolicy::TYPE_INSURANCE && $newPolicy->vehicle) {
            $this->expiryService->syncVehicleInsuranceExpiry($newPolicy->vehicle);
        }

        AuditLog::record(
            action:   'insurance_policy.renewed',
            entity:   'InsurancePolicy',
            entityId: (string) $newPolicy->getKey(),
            before:   ['previous_policy_id' => (string) $policy->getKey()],
            after:    $data,
        );

        return redirect()->route('insurance.show', $newPolicy)
                         ->with('success', 'Policy renewed successfully.');
    }
}
