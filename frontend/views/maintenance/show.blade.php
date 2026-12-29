@extends('layouts.app')

@section('title', 'Work Order Details')
@section('page-title', 'Work Order Details')

@section('content')
@if($workOrder->status === \App\Models\WorkOrder::STATUS_PENDING_APPROVAL)
<details class="bg-white border rounded p-4 mb-4"><summary class="text-red-700 cursor-pointer">Reject pending work order</summary>@if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
<form method="POST" action="{{ route('maintenance.reject',$workOrder) }}" class="flex gap-3 mt-3">@csrf @method('PATCH')<input required name="reason" maxlength="1000" placeholder="Reason for rejection" class="border p-2 flex-1"><button class="bg-red-700 text-white rounded p-2">Reject work order</button></form>
@endif</details>
@endif
<div class="max-w-4xl mx-auto space-y-5">

    @if(
        $workOrder->status === \App\Models\WorkOrder::STATUS_COMPLETED
        && auth()->user()?->is_active
        && in_array(auth()->user()?->role, [
            'super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin',
        ], true)
    )
        <div class="bg-white border rounded-xl p-6">
            <h2 class="text-lg font-semibold mb-4">
                Close work order
            </h2>

            <p class="text-sm text-slate-600 mb-4">
                Closing posts the recorded cost to the vehicle.
                For preventive maintenance, it also updates the next service mileage.
            </p>

            @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
<form method="POST"
                action="{{ route('maintenance.close', $workOrder->getKey()) }}"
                class="space-y-4">
                @csrf
                @method('PATCH')

                @if($workOrder->scope === \App\Models\WorkOrder::SCOPE_PREVENTIVE)
                    <div>
                        <label for="service_interval_km"
                            class="block text-sm mb-1">
                            Distance until next service (km)
                        </label>

                        <input id="service_interval_km"
                            name="service_interval_km"
                            type="number"
                            min="1"
                            max="1000000"
                            step="1"
                            value="{{ old('service_interval_km', 10000) }}"
                            required
                            class="w-full border rounded p-2">

                        <p class="text-xs text-slate-500 mt-1">
                            Added to the odometer reading recorded at completion.
                            Confirm the appropriate interval for this vehicle.
                        </p>
                    </div>
                @endif

                <div><label class="block text-sm">Next service interval (days; preventive orders)</label>
<input class="w-full border rounded p-2" type="number" name="service_interval_days" min="1" max="3650" value="{{ old('service_interval_days', 180) }}" required></div>
<label class="flex items-start gap-2 text-sm">
                    <input type="checkbox"
                        name="closure_confirmed"
                        value="1"
                        required
                        class="mt-1">
                    <span>
                        I have reviewed the parts, final cost, completion details
                        and applicable service interval.
                    </span>
                </label>

                <button type="submit"
                        class="bg-green-700 text-white px-4 py-2 rounded">
                    Close work order
                </button>
            </form>
@endif
        </div>
    @endif

    @if($workOrder->status === \App\Models\WorkOrder::STATUS_CLOSED)
        <div class="bg-green-50 border rounded-xl p-5">
            <p class="font-semibold">Work order closed</p>
            <p class="text-sm mt-1">
                Cost posted to vehicle:
                BDT {{ number_format((float) $workOrder->posted_cost, 2) }}
            </p>
        </div>
    @endif

    @if(
        $workOrder->status === \App\Models\WorkOrder::STATUS_IN_PROGRESS
        && auth()->user()?->is_active
        && in_array(auth()->user()?->role, [
            'super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin',
        ], true)
    )
        <div class="bg-white border rounded-xl p-6">
            <h2 class="text-lg font-semibold mb-4">Complete repair</h2>

            @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
<form method="POST"
                action="{{ route('maintenance.complete', $workOrder->getKey()) }}"
                class="space-y-4">
                @csrf
                @method('PATCH')

                <div>
                    <label for="completed_date" class="block text-sm mb-1">
                        Completion date
                    </label>
                    <input id="completed_date"
                        name="completed_date"
                        type="date"
                        min="{{ $workOrder->created_at->format('Y-m-d') }}"
                        max="{{ now()->toDateString() }}"
                        value="{{ old('completed_date', now()->toDateString()) }}"
                        required
                        class="w-full border rounded p-2">
                </div>

                <div>
                    <label for="odometer_at_service" class="block text-sm mb-1">
                        Odometer reading at completion (km)
                    </label>
                    <input id="odometer_at_service"
                        name="odometer_at_service"
                        type="number"
                        min="0"
                        max="10000000"
                        step="0.1"
                        value="{{ old('odometer_at_service') }}"
                        required
                        class="w-full border rounded p-2">
                </div>

                <div>
                    <label for="invoice_reference" class="block text-sm mb-1">
                        Invoice reference (optional)
                    </label>
                    <input id="invoice_reference"
                        name="invoice_reference"
                        type="text"
                        maxlength="100"
                        value="{{ old('invoice_reference') }}"
                        class="w-full border rounded p-2">
                </div>

                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox"
                        name="parts_confirmed"
                        value="1"
                        required
                        class="mt-1">
                    <span>
                        I have reviewed the parts list and recorded all parts used.
                        No further parts can be issued after completion.
                    </span>
                </label>

                <button type="submit"
                        class="bg-green-700 text-white px-4 py-2 rounded">
                    Complete repair
                </button>
            </form>
@endif
        </div>
    @endif

    @if($workOrder->completed_date)
        <div class="bg-white border rounded-xl p-5">
            <p class="font-semibold">Repair completion details</p>
            <p class="text-sm mt-2">
                Completed:
                {{ $workOrder->completed_date->format('d M Y') }}
            </p>
            <p class="text-sm">
                Odometer:
                {{ number_format((float) $workOrder->odometer_at_service, 1) }} km
            </p>
            <p class="text-sm">
                Invoice: {{ $workOrder->invoice_reference ?: '-' }}
            </p>
        </div>
    @endif

    @if(
        $workOrder->status === \App\Models\WorkOrder::STATUS_ASSIGNED
        && auth()->user()?->is_active
        && in_array(auth()->user()?->role, [
            'super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin',
        ], true)
    )
        <div class="bg-white border rounded-xl p-5">
            <p class="text-sm text-slate-600 mb-3">
                Start the repair when the assigned vendor begins work.
            </p>

            @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
<form method="POST"
                action="{{ route('maintenance.start', $workOrder->getKey()) }}">
                @csrf
                @method('PATCH')

                <button type="submit"
                        class="bg-blue-700 text-white px-4 py-2 rounded">
                    Start repair
                </button>
            </form>
@endif
        </div>
    @endif

    @if(
        $workOrder->status === \App\Models\WorkOrder::STATUS_APPROVED
        && auth()->user()?->is_active
        && in_array(auth()->user()?->role, [
            'super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin',
        ], true)
    )
        <div class="bg-white border rounded-xl p-6">
            <h2 class="text-lg font-semibold mb-4">
                Assign vendor
            </h2>

            @if($vendors->isEmpty())
                <p class="text-sm text-slate-600">
                    Create an active vendor in Vendors &amp; Repair Shops first.
                </p>
            @else
                @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
<form method="POST"
                    action="{{ route('maintenance.assign-vendor', $workOrder->getKey()) }}"
                    class="space-y-4">
                    @csrf
                    @method('PATCH')

                    <div>
                        <label for="assigned_vendor"
                            class="block text-sm mb-1">
                            Vendor
                        </label>

                        <select id="assigned_vendor"
                                name="vendor_id"
                                required
                                class="w-full border rounded p-2">
                            <option value="">Choose a vendor</option>

                            @foreach($vendors as $vendor)
                                <option
                                    value="{{ $vendor->getKey() }}"
                                    @selected(
                                        (string) old('vendor_id') ===
                                        (string) $vendor->getKey()
                                    )
                                >
                                    {{ $vendor->business_name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="scheduled_date"
                            class="block text-sm mb-1">
                            Scheduled completion date
                        </label>

                        <input id="scheduled_date"
                            name="scheduled_date"
                            type="date"
                            min="{{ now()->toDateString() }}"
                            value="{{ old('scheduled_date', now()->toDateString()) }}"
                            required
                            class="w-full border rounded p-2">
                    </div>

                    <button type="submit"
                            class="bg-blue-700 text-white px-4 py-2 rounded">
                        Assign vendor
                    </button>
                </form>
@endif
            @endif
        </div>
    @endif

    @if($workOrder->vendor_id)
        <div class="bg-white border rounded-xl p-5">
            <p class="text-sm text-slate-500">Assigned vendor</p>
            <p class="font-semibold">
                {{ $assignedVendor?->business_name ?? 'Vendor unavailable' }}
            </p>

            <p class="text-sm mt-2">
                Scheduled completion:
                {{ $workOrder->scheduled_date?->format('d M Y') ?? '-' }}
            </p>
        </div>
    @endif

    @if(
        in_array($workOrder->status, [
            \App\Models\WorkOrder::STATUS_APPROVED,
            \App\Models\WorkOrder::STATUS_IN_PROGRESS,
        ], true)
        && auth()->user()?->is_active
        && in_array(auth()->user()?->role, [
            'super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin',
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
                @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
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
            'super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin',
        ], true)
    )
        <div class="bg-white border rounded-xl p-5">
            <p class="text-sm text-slate-600 mb-3">
                Review the vehicle, description and labor cost before approval.
            </p>

            @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
<form method="POST"
                action="{{ route('maintenance.approve', $workOrder->getKey()) }}">
                @csrf
                @method('PATCH')

                <button type="submit"
                        class="bg-blue-700 text-white px-4 py-2 rounded">
                    Approve work order
                </button>
            </form>
@endif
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
