<?php

namespace App\Http\Controllers;

use App\Models\Vendor;
use App\Services\VendorPerformanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class VendorController extends Controller
{
    private function authorizeManager(Request $request): void
    {
        abort_unless(
            $request->user()
            && $request->user()->is_active
            && in_array($request->user()->role, [
                'fleet_manager', 'manager', 'admin', 'super_admin',
            ], true),
            403
        );
    }

    public function index(
        Request $request,
        VendorPerformanceService $performance
    ) {
        $this->authorizeManager($request);

        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'edit' => ['nullable', 'string'],
        ]);

        $vendors = Vendor::search($request->input('search'))
            ->orderBy('business_name')
            ->paginate(10)
            ->withQueryString();

        $scores = [];
        foreach ($vendors as $vendor) {
            $scores[(string) $vendor->getKey()] =
                $performance->calculate($vendor);
        }

        $editing = $request->filled('edit')
            ? Vendor::findOrFail($request->input('edit'))
            : new Vendor(['is_active' => true]);

        return view('vendors.index', compact(
            'vendors', 'scores', 'editing'
        ));
    }

    public function store(Request $request)
    {
        $this->authorizeManager($request);

        $data = $this->validatedData($request);
        $data['vendor_ref'] = 'VND-' . Str::uuid();

        Vendor::create($data);

        return redirect()->route('vendors.index')
            ->with('success', 'Vendor added successfully.');
    }

    public function update(Request $request, string $vendor)
    {
        $this->authorizeManager($request);

        $record = Vendor::findOrFail($vendor);
        $record->update($this->validatedData($request));

        return redirect()->route('vendors.index')
            ->with('success', 'Vendor updated successfully.');
    }

    private function validatedData(Request $request): array
    {
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:150'],
            'vendor_type' => [
                'required',
                Rule::in(array_keys(Vendor::TYPES)),
            ],
            'contact_person' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['required', 'string', 'max:500'],
            'service_specialties' => ['nullable', 'array'],
            'service_specialties.*' => [
                'string',
                Rule::in(Vendor::SPECIALTIES),
            ],
            'is_active' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $data['is_active'] = $request->boolean('is_active');
        $data['service_specialties'] =
            $data['service_specialties'] ?? [];

        return $data;
    }
}