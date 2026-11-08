<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Vendor;
use App\Models\WorkOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\Rule;
use MongoDB\BSON\Regex;

class VendorController extends Controller
{
    use RequiresMaintenanceRole;

    public function index(Request $request): View
    {
        $this->authorizeMaintenanceRead();
        $q = Vendor::query();
        if ($request->filled('q')) {
            $term = preg_quote((string) $request->input('q'), '/');
            $q->where('name', 'REGEX', new Regex($term, 'i'));
        }
        if ($request->filled('category')) $q->where('category', $request->input('category'));
        return view('vendors.index', ['vendors' => $q->orderBy('name')->paginate(15)->withQueryString(), 'categories' => Vendor::CATEGORIES]);
    }

    public function create(): View
    {
        $this->authorizeMaintenanceWrite();
        return view('vendors.form', ['vendor' => new Vendor, 'categories' => Vendor::CATEGORIES]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        $data = $this->validated($request);
        $vendor = Vendor::create($data + ['active' => true, 'jobs_completed' => 0]);
        AuditLog::record('vendor.created', 'Vendor', (string) $vendor->getKey(), null, $vendor->toArray());
        return redirect()->route('vendors.show', $vendor)->with('success', 'Vendor added.');
    }

    public function show(Vendor $vendor): View
    {
        $this->authorizeMaintenanceRead();
        $orders = WorkOrder::where('vendor_id', (string) $vendor->getKey())->orderByDesc('created_at')->paginate(10);
        return view('vendors.show', compact('vendor', 'orders'));
    }

    public function edit(Vendor $vendor): View
    {
        $this->authorizeMaintenanceWrite();
        return view('vendors.form', ['vendor' => $vendor, 'categories' => Vendor::CATEGORIES]);
    }

    public function update(Request $request, Vendor $vendor): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        $data = $this->validated($request) + ['active' => $request->boolean('active')];
        $before = $vendor->toArray();
        $vendor->update($data);
        AuditLog::record('vendor.updated', 'Vendor', (string) $vendor->getKey(), $before, $vendor->fresh()->toArray());
        return redirect()->route('vendors.show', $vendor)->with('success', 'Vendor updated.');
    }

    public function destroy(Vendor $vendor): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        if ($vendor->workOrders()->exists()) {
            return back()->with('error', 'This vendor has work-order history. Deactivate instead of deleting.');
        }
        AuditLog::record('vendor.deleted', 'Vendor', (string) $vendor->getKey(), $vendor->toArray(), null);
        $vendor->delete();
        return redirect()->route('vendors.index')->with('success', 'Vendor deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(Vendor::CATEGORIES)],
            'contact_person' => ['nullable', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
    }
}
