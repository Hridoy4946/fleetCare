@extends('layouts.app')
@section('page-title','Warehouse Stock Ledger')
@section('content')
@include('partials.module-errors')
<div class="space-y-5"><a href="{{ route('inventory.index') }}" class="text-blue-700">← Inventory</a>
<form method="GET" class="grid md:grid-cols-5 gap-3 bg-white p-4 rounded border">
<label>Part name / SKU<input name="part" value="{{ request('part') }}" class="border p-2 w-full"></label>
<label>Movement<select name="type" class="border p-2 w-full"><option value="">All</option>@foreach(['receipt','issue'] as $type)<option value="{{ $type }}" @selected(request('type')===$type)>{{ ucfirst($type) }}</option>@endforeach</select></label>
<label>From<input type="date" name="from" value="{{ request('from') }}" class="border p-2 w-full"></label><label>To<input type="date" name="to" value="{{ request('to') }}" class="border p-2 w-full"></label><button class="bg-blue-700 text-white rounded p-2">Filter ledger</button></form>
<div class="bg-white p-4 border rounded overflow-x-auto"><table class="w-full text-sm text-left"><thead><tr><th>Date</th><th>Part</th><th>Movement</th><th>Qty</th><th>Balance</th><th>Unit cost (BDT)</th><th>Reference / work order</th></tr></thead><tbody>
@forelse($movements as $m)<tr class="border-b"><td class="py-3">{{ $m->created_at?->format('d M Y H:i') }}</td><td>{{ optional($parts->get($m->spare_part_id))->sku ?? $m->spare_part_id }}</td><td>{{ $m->type }}<div class="text-xs text-slate-500">{{ $m->movement_ref }}</div></td><td>{{ $m->quantity }}</td><td>{{ $m->balance_before }} → {{ $m->balance_after }}</td><td>{{ number_format($m->unit_cost,2) }}</td><td>@if($m->work_order_id)<a class="text-blue-700" href="{{ route('maintenance.show',$m->work_order_id) }}">Work order</a>@else{{ $m->reference }}@endif</td></tr>@empty<tr><td colspan="7" class="p-5">No matching movements.</td></tr>@endforelse</tbody></table>{{ $movements->links() }}</div></div>
@endsection
