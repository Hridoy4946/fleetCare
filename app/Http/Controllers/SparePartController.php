<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SparePart;
use App\Models\ReorderAlert;
use App\Services\ReorderAlertService;
use App\Models\StockMovement;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use MongoDB\BSON\Regex;
use Illuminate\View\View;

class SparePartController extends Controller
{
    use RequiresMaintenanceRole;

    public function __construct(private InventoryService $inventory) {}

    public function index(Request $request): View
    {
        $this->authorizeMaintenanceRead();
        $query = SparePart::query();
        if ($request->boolean('low_stock')) $query->whereRaw(['$expr' => ['$lte' => ['$stock_quantity', '$reorder_level']]]);
        if ($request->filled('q')) {
            $term = preg_quote((string) $request->input('q'), '/');
            $query->where(function ($q) use ($term) {
                $q->where('name', 'REGEX', new Regex($term, 'i'))->orWhere('sku', 'REGEX', new Regex($term, 'i'));
            });
        }
        return view('parts.index', ['parts' => $query->orderBy('name')->paginate(15)->withQueryString(),
            'lowStockCount' => SparePart::get()->filter(fn ($p) => $p->isLowStock())->count(),
            'reorderAlerts' => ReorderAlert::where('status', 'Open')->orderByDesc('raised_at')->limit(10)->get()]);
    }

    public function create(): View
    {
        $this->authorizeMaintenanceWrite();
        return view('parts.form', ['part' => new SparePart, 'categories' => SparePart::CATEGORIES]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        $data = $this->validated($request);
        $data['stock_quantity'] = 0;
        $data['active'] = true;
        $part = SparePart::create($data);
        app(ReorderAlertService::class)->reconcile($part);
        AuditLog::record('spare_part.created', 'SparePart', (string) $part->getKey(), null, $part->toArray());
        return redirect()->route('parts.show', $part)->with('success', 'Part created with zero stock. Receive stock to begin.');
    }

    public function show(SparePart $part): View
    {
        $this->authorizeMaintenanceRead();
        $movements = StockMovement::where('spare_part_id', (string) $part->getKey())->orderByDesc('created_at')->paginate(20);
        return view('parts.show', compact('part', 'movements'));
    }

    public function edit(SparePart $part): View
    {
        $this->authorizeMaintenanceWrite();
        return view('parts.form', ['part' => $part, 'categories' => SparePart::CATEGORIES]);
    }

    public function update(Request $request, SparePart $part): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        $before = $part->toArray();
        $part->update($this->validated($request, $part) + ['active' => $request->boolean('active')]);
        app(ReorderAlertService::class)->reconcile($part->fresh());
        AuditLog::record('spare_part.updated', 'SparePart', (string) $part->getKey(), $before, $part->fresh()->toArray());
        return redirect()->route('parts.show', $part)->with('success', 'Part details updated.');
    }

    public function receive(Request $request, SparePart $part): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:1000000'], 'notes' => ['nullable', 'string', 'max:500']]);
        $this->inventory->receive($part, (int) $data['quantity'], (string) ($data['notes'] ?? ''));
        return back()->with('success', 'Stock received and ledger updated.');
    }

    private function validated(Request $request, ?SparePart $part = null): array
    {
        return $request->validate([
            'sku' => ['required', 'string', 'max:40', Rule::unique('mongodb.spare_parts', 'sku')->ignore($part?->getKey(), '_id')],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(SparePart::CATEGORIES)],
            'unit' => ['required', 'string', 'max:30'],
            'unit_cost' => ['required', 'numeric', 'min:0'],
            'reorder_level' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
    }
}
