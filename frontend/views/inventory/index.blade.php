@extends('layouts.app')

@section('title', 'Spare Parts')
@section('page-title', 'Spare Parts Inventory')

@section('content')
<div class="space-y-6">

    @if($errors->any())
        <div class="rounded bg-red-100 p-4 text-red-800">
            <ul class="list-disc pl-5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="rounded-xl border bg-white p-5">
        <h2 class="mb-4 text-lg font-semibold">Add spare part</h2>

        @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
<form method="POST" action="{{ route('inventory.store') }}"
              class="grid gap-4 md:grid-cols-3">
            @csrf

            <label>
                SKU
                <input name="sku" value="{{ old('sku') }}"
                       required maxlength="50" placeholder="FILTER-001"
                       class="mt-1 w-full rounded border p-2">
            </label>

            <label>
                Part name
                <input name="name" value="{{ old('name') }}"
                       required maxlength="150"
                       class="mt-1 w-full rounded border p-2">
            </label>

            <label>
                Category
                <select name="category" class="mt-1 w-full rounded border p-2">
                    @foreach(\App\Models\SparePart::CATEGORIES as $key => $label)
                        <option value="{{ $key }}" @selected(old('category') === $key)>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </label>

            <label>
                Unit
                <select name="unit" class="mt-1 w-full rounded border p-2">
                    @foreach(\App\Models\SparePart::UNITS as $key => $label)
                        <option value="{{ $key }}" @selected(old('unit') === $key)>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </label>

            <label>
                Reorder level
                <input type="number" name="reorder_level"
                       min="0" max="1000000" step="0.001"
                       value="{{ old('reorder_level', 5) }}" required
                       class="mt-1 w-full rounded border p-2">
            </label>

            <label>
                Catalog unit cost (BDT)
                <input type="number" name="unit_cost"
                       min="0" max="100000000" step="0.01"
                       value="{{ old('unit_cost', 0) }}" required
                       class="mt-1 w-full rounded border p-2">
            </label>

            <label>
                Warehouse location
                <input name="location" value="{{ old('location') }}"
                       maxlength="100" placeholder="Shelf A1"
                       class="mt-1 w-full rounded border p-2">
            </label>

            <div class="md:col-span-3">
                <button class="rounded bg-blue-700 px-4 py-2 text-white">
                    Create part
                </button>
                <p class="mt-2 text-sm text-slate-500">
                    New parts start with zero stock. Record receipts below.
                </p>
            </div>
        </form>
@endif
    </section>

    <section class="rounded-xl border bg-white p-5">
        <h2 class="mb-4 text-lg font-semibold">Stock levels</h2>

        <form method="GET" action="{{ route('inventory.index') }}"
              class="mb-4 flex gap-2">
            <input name="search" value="{{ request('search') }}"
                   placeholder="Search part name or SKU"
                   aria-label="Search inventory"
                   class="w-full rounded border p-2">
            <button class="rounded bg-slate-800 px-4 text-white">
                Search
            </button>
            <a href="{{ route('inventory.index') }}"
               class="p-2 text-blue-700">Reset</a>
        </form>

        <div class="space-y-4">
            @forelse($parts as $part)
                <article class="rounded-lg border p-4">
                    <div class="flex flex-wrap justify-between gap-3">
                        <div>
                            <h3 class="font-semibold">{{ $part->name }}</h3>
                            <p class="text-sm text-slate-500">
                                {{ $part->sku }} · {{ $part->location ?: 'No location' }}
                            </p>
                        </div>
                        <div class="text-right">
                            <p class="font-semibold">
                                {{ $part->quantity_in_stock }} {{ $part->unit }}
                            </p>
                            <p class="text-sm">
                                Reorder level: {{ $part->reorder_level }}
                            </p>
                            @if($part->isLowStock())
                                <span class="text-sm font-semibold text-red-700">
                                    Low stock — reorder needed
                                </span>
                            @else
                                <span class="text-sm text-green-700">
                                    Stock above reorder level
                                </span>
                            @endif
                        </div>
                    </div>

                    <details class="mt-3"><summary class="text-blue-700 cursor-pointer">Edit catalog settings</summary>
                    @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
<form method="POST" action="{{ route('inventory.update',$part->getKey()) }}" class="grid md:grid-cols-4 gap-3 mt-3">@csrf @method('PUT')
                    <label>Reorder level<input required type="number" name="reorder_level" min="0" step="{{ $part->unit==='litre' ? '0.001' : '1' }}" value="{{ $part->reorder_level }}" class="border w-full p-2"></label>
                    <label>Catalog unit cost<input required type="number" name="unit_cost" min="0" step="0.01" value="{{ $part->unit_cost }}" class="border w-full p-2"></label>
                    <label>Location<input name="location" maxlength="100" value="{{ $part->location }}" class="border w-full p-2"></label><button class="bg-blue-700 text-white p-2 rounded">Update catalog</button></form>
@endif</details>
                    @if($part->is_active)
                        <details class="mt-3">
                            <summary class="cursor-pointer font-medium text-blue-700">
                                Receive stock
                            </summary>

                            @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
<form method="POST"
                                  action="{{ route('inventory.receive', $part->getKey()) }}"
                                  class="mt-3 grid gap-3 md:grid-cols-3">
                                @csrf
                                <input
                                    type="hidden"
                                    name="request_id"
                                    value="{{ (string) \Illuminate\Support\Str::uuid() }}"
                                >

                                <label>
                                    Quantity received
                                    <input type="number" name="quantity"
                                           min="{{ $part->unit === 'litre' ? '0.001' : '1' }}"
                                           step="{{ $part->unit === 'litre' ? '0.001' : '1' }}"
                                           max="1000000" required
                                           class="mt-1 w-full rounded border p-2">
                                </label>
                                <label>
                                    Receipt unit cost (BDT)
                                    <input type="number" name="unit_cost"
                                           min="0" max="100000000" step="0.01"
                                           value="{{ $part->unit_cost }}" required
                                           class="mt-1 w-full rounded border p-2">
                                </label>
                                <label>
                                    Receipt/invoice reference
                                    <input name="reference" maxlength="100" required
                                           placeholder="REC-001"
                                           class="mt-1 w-full rounded border p-2">
                                </label>
                                <label class="md:col-span-3">
                                    Notes (optional)
                                    <input name="notes" maxlength="1000"
                                           class="mt-1 w-full rounded border p-2">
                                </label>
                                <button class="rounded bg-blue-700 px-4 py-2 text-white">
                                    Record receipt
                                </button>
                            </form>
@endif
                        </details>
                    @endif
                </article>
            @empty
                <p class="py-6 text-center text-slate-500">No parts found.</p>
            @endforelse
        </div>

        <div class="mt-4">{{ $parts->links() }}</div>
    </section>

    <section class="rounded-xl border bg-white p-5">
        <h2 class="mb-4 text-lg font-semibold">Latest 20 stock movements</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-100">
                    <tr>
                        <th class="p-3">Date</th>
                        <th class="p-3">Part</th>
                        <th class="p-3">Type</th>
                        <th class="p-3">Quantity</th>
                        <th class="p-3">Before → After</th>
                        <th class="p-3">Unit cost</th>
                        <th class="p-3">Reference</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($movements as $movement)
                        <tr class="border-b">
                            <td class="p-3">
                                {{ $movement->occurred_at?->format('d M Y H:i') }}
                            </td>
                            <td class="p-3">
                                {{ $movementParts->get((string) $movement->spare_part_id)?->sku
                                    ?? $movement->spare_part_id }}
                            </td>
                            <td class="p-3">{{ ucfirst($movement->type) }}</td>
                            <td class="p-3">{{ $movement->quantity }}</td>
                            <td class="p-3">
                                {{ $movement->balance_before }}
                                → {{ $movement->balance_after }}
                            </td>
                            <td class="p-3">{{ $movement->unit_cost }}</td>
                            <td class="p-3">{{ $movement->reference }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-6 text-center text-slate-500">
                                No stock movements recorded.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
