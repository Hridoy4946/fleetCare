<?php

namespace App\Http\Controllers;

use App\Models\SparePart;
use App\Models\StockMovement;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SparePartController extends Controller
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

    public function index(Request $request)
    {
        $this->authorizeManager($request);

        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $parts = SparePart::search($request->input('search'))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        $movements = StockMovement::orderByDesc('created_at')
            ->limit(20)
            ->get();

        $movementParts = SparePart::whereIn(
            '_id',
            $movements->pluck('spare_part_id')->unique()->values()->all()
        )->get()->keyBy(fn ($part) => (string) $part->getKey());

        return view('inventory.index', compact(
            'parts', 'movements', 'movementParts'
        ));
    }

    public function store(Request $request)
    {
        $this->authorizeManager($request);

        $request->validate([
            'sku' => ['required', 'string', 'max:50'],
        ]);

        $request->merge([
            'sku' => strtoupper(trim($request->input('sku'))),
        ]);

        $data = $request->validate([
            'sku' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Z0-9][A-Z0-9_-]*$/',
                Rule::unique(SparePart::class, 'sku'),
            ],
            'name' => ['required', 'string', 'max:150'],
            'category' => [
                'required', Rule::in(array_keys(SparePart::CATEGORIES)),
            ],
            'unit' => [
                'required', Rule::in(array_keys(SparePart::UNITS)),
            ],
            'reorder_level' => [
                'required', 'numeric', 'min:0', 'max:1000000',
            ],
            'unit_cost' => [
                'required', 'numeric', 'min:0', 'max:100000000',
            ],
            'location' => ['nullable', 'string', 'max:100'],
        ]);

        $data['is_active'] = true;
        SparePart::create($data);

        return redirect()->route('inventory.index')
            ->with('success', 'Part created with zero stock. Use Receive stock to add quantities.');
    }

    public function receive(
        Request $request,
        string $part,
        InventoryService $inventory
    ) {
        $this->authorizeManager($request);

        $record = SparePart::findOrFail($part);

        $reference = $inventory->receive(
            $record,
            $request->only(
                'request_id',
                'quantity',
                'unit_cost',
                'reference',
                'notes'
            ),
            $request->user()
        );

        return redirect()->route('inventory.index')
            ->with('success', 'Stock received. Movement: ' . $reference);
    }
}