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
                'super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin',
                ...($request->isMethodSafe() ? ['super_admin','finance'] : []),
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

        $parts = SparePart::filterSearch($request->input('search'))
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

        if ($data['unit'] !== 'litre' && (float)$data['reorder_level'] != round((float)$data['reorder_level'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['reorder_level'=>'Use a whole number for this unit.']);
        }
        $data['reorder_level']=round((float)$data['reorder_level'],3);
        $data['is_active'] = true;
        SparePart::create($data);

        return redirect()->route('inventory.index')
            ->with('success', 'Part created with zero stock. Use Receive stock to add quantities.');
    }

    public function ledger(Request $request)
    {
        $d=$request->validate(['part'=>'nullable|string|max:100','type'=>'nullable|in:receipt,issue','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from']);
        $q=StockMovement::query();
        if($request->filled('part')) $q->whereIn('spare_part_id',SparePart::filterSearch($d['part'])->get()->map(fn($p)=>(string)$p->getKey())->all());
        if($request->filled('type')) $q->where('type',$d['type']);
        if($request->filled('from')) $q->where('created_at','>=',\Carbon\Carbon::parse($d['from'])->startOfDay());
        if($request->filled('to')) $q->where('created_at','<=',\Carbon\Carbon::parse($d['to'])->endOfDay());
        $movements=$q->orderByDesc('created_at')->paginate(30)->withQueryString();
        $parts=SparePart::whereIn('_id',$movements->pluck('spare_part_id')->unique()->all())->get()->keyBy(fn($p)=>(string)$p->getKey());
        return view('inventory.ledger',compact('movements','parts'));
    }
    public function reorder()
    {
        // Evaluate as numbers; legacy reorder levels may be stored as strings.
        $parts=SparePart::where('is_active',true)->orderBy('name')->get()->filter(fn($p)=>$p->isLowStock());
        return view('inventory.reorder',compact('parts'));
    }
    public function update(Request $request, string $part)
    {
        $p=SparePart::findOrFail($part);
        $data=$request->validate(['reorder_level'=>'required|numeric|min:0|max:1000000','unit_cost'=>'required|numeric|min:0|max:100000000','location'=>'nullable|string|max:100']);
        if($p->unit!=='litre' && (float)$data['reorder_level']!=round((float)$data['reorder_level'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['reorder_level'=>'Use a whole number for this unit.']);
        }
        $p->update($data);
        return back()->with('success','Catalog settings updated. Historical movement costs are unchanged.');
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
