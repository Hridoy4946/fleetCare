@extends('layouts.app')

@section('title', 'Work Order Details')
@section('page-title', 'Work Order Details')

@section('content')
<div class="max-w-4xl mx-auto space-y-5">

    @if(
        in_array($workOrder->status, [
            \App\Models\WorkOrder::STATUS_APPROVED,
            \App\Models\WorkOrder::STATUS_IN_PROGRESS,
        ], true)
        && auth()->user()?->is_active
        && in_array(auth()->user()?->role, [
            'fleet_manager', 'manager', 'admin', 'super_admin',
        ], true)
    )
        <div class="bg-white border rounded-xl p-6">
            <h2 class="text-lg font-semibold mb-4">
                Issue spare part
            </h2>

            <p class="text-sm text-slate-500 mb-4">
                Issuing a part reduces inventory and adds its catalog cost
                to this work order.
            </p>

            @if($spareParts->isEmpty())
                <p class="text-sm text-slate-500">
                    Add an active spare part in Spare Parts Inventory first.
                </p>
            @else
                <form method="POST"
                    action="{{ route('maintenance.parts.issue', $workOrder->getKey()) }}"
                    class="space-y-4">
                    @csrf

                    <input type="hidden"
                        name="request_id"
                        value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                    <div>
                        <label for="issue_part"
                            class="block text-sm mb-1">
                            Spare part
                        </label>

                        <select id="issue_part"
                                name="spare_part_id"
                                required
                                class="w-full border rounded p-2">
                            <option value="">Choose a part</option>

                            @foreach($spareParts as $sparePart)
                                <option
                                    value="{{ $sparePart->getKey() }}"
                                    @selected(
                                        (string) old('spare_part_id') ===
                                        (string) $sparePart->getKey()
                                    )
                                >
                                    {{ $sparePart->sku }}
                                    — {{ $sparePart->name }}
                                    — Available: {{ $sparePart->quantity_in_stock }}
                                    {{ $sparePart->unit }}
                                    — BDT {{ number_format((float) $sparePart->unit_cost, 2) }}
                                    each
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="issue_quantity"
                            class="block text-sm mb-1">
                            Quantity to issue
                        </label>

                        <input id="issue_quantity"
                            name="quantity"
                            type="number"
                            min="0.001"
                            max="1000000"
                            step="0.001"
                            value="{{ old('quantity', 1) }}"
                            required
                            class="w-full border rounded p-2">

                        <p class="text-xs text-slate-500 mt-1">
                            Use whole quantities for pieces, sets and bottles.
                            Litres allow up to three decimal places.
                        </p>
                    </div>

                    <button type="submit"
                            class="bg-blue-700 text-white px-4 py-2 rounded">
                        Issue part
                    </button>
                </form>
            @endif
        </div>
    @endif

    @if($errors->any())
        <div class="bg-red-50 text-red-700 border rounded-xl p-4">
            <ul class="list-disc pl-5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if(
        $workOrder->status === \App\Models\WorkOrder::STATUS_PENDING_APPROVAL
        && auth()->user()?->is_active
        && in_array(auth()->user()?->role, [
            'fleet_manager', 'manager', 'admin', 'super_admin',
        ], true)
    )
        <div class="bg-white border rounded-xl p-5">
            <p class="text-sm text-slate-600 mb-3">
                Review the vehicle, description and labor cost before approval.
            </p>

            <form method="POST"
                action="{{ route('maintenance.approve', $workOrder->getKey()) }}">
                @csrf
                @method('PATCH')

                <button type="submit"
                        class="bg-blue-700 text-white px-4 py-2 rounded">
                    Approve work order
                </button>
            </form>
        </div>
    @endif

    <a href="{{ route('maintenance.index') }}"
       class="inline-block text-blue-700 text-sm">
        &larr; Back to work orders
    </a>

    <div class="bg-white border rounded-xl p-6">
        <h2 class="text-lg font-semibold mb-5">
            Maintenance work order
        </h2>

        <dl class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <div>
                <dt class="text-sm text-slate-500">Vehicle</dt>
                <dd class="font-semibold">
                    {{ optional($workOrder->vehicle)->plate_number ?? 'Vehicle unavailable' }}
                </dd>
            </div>

            <div>
                <dt class="text-sm text-slate-500">Status</dt>
                <dd class="font-semibold">
                    {{ $workOrder->status }}
                </dd>
            </div>

            <div>
                <dt class="text-sm text-slate-500">Maintenance type</dt>
                <dd>{{ $workOrder->scope }}</dd>
            </div>

            <div>
                <dt class="text-sm text-slate-500">Created</dt>
                <dd>
                    {{ $workOrder->created_at?->format('d M Y, H:i') ?? '-' }}
                </dd>
            </div>

            <div class="md:col-span-2">
                <dt class="text-sm text-slate-500">Description</dt>
                <dd class="whitespace-pre-wrap">{{ $workOrder->description }}</dd>
            </div>

            <div>
                <dt class="text-sm text-slate-500">Labor cost</dt>
                <dd>
                    BDT {{ number_format((float) $workOrder->labor_cost, 2) }}
                </dd>
            </div>

            <div>
                <dt class="text-sm text-slate-500">Total recorded cost</dt>
                <dd class="font-semibold">
                    BDT {{ number_format((float) $workOrder->cost, 2) }}
                </dd>
            </div>
        </dl>
    </div>

    <div class="bg-white border rounded-xl p-6">
        <h2 class="text-lg font-semibold mb-4">Parts consumed</h2>

        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="p-3">Part</th>
                        <th class="p-3">Quantity</th>
                        <th class="p-3">Unit cost (BDT)</th>
                        <th class="p-3">Total (BDT)</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse(($workOrder->parts_consumed ?? []) as $part)
                        <tr class="border-t">
                            <td class="p-3">
                                {{ $part['name'] ?? $part['sku'] ?? $part['spare_part_id'] ?? 'Part' }}
                            </td>
                            <td class="p-3">{{ $part['qty'] ?? 0 }}</td>
                            <td class="p-3">
                                {{ number_format((float) ($part['unit_cost'] ?? 0), 2) }}
                            </td>
                            <td class="p-3">
                                {{ number_format(
                                    (float) ($part['qty'] ?? 0)
                                    * (float) ($part['unit_cost'] ?? 0),
                                    2
                                ) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4"
                                class="p-4 text-center text-slate-500">
                                No parts have been recorded for this work order.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection