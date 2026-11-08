@extends('layouts.app')
@section('title','Spare Parts Inventory')
@section('page-title','Spare Parts & Warehouse')
@section('content')
<div class="space-y-5">
 <div class="flex flex-wrap justify-between items-center gap-3"><p class="text-sm text-slate-600">{{ $lowStockCount }} SKU(s) at or below reorder level.</p>@if(in_array(auth()->user()->role,['fleet_manager','maintenance_staff']))<a href="{{ route('parts.create') }}" class="bg-fleet-600 text-white rounded px-4 py-2 text-sm">+ New Part</a>@endif</div>
 @if($reorderAlerts->isNotEmpty())
 <div class="rounded-xl border border-amber-200 bg-amber-50 p-4"><h2 class="font-semibold text-amber-900">Fleet Manager Reorder Alerts</h2><p class="text-xs text-amber-800 mb-2">Automatically raised at/below the stock minimum; resolved when stock is replenished.</p>
  <div class="flex flex-wrap gap-2">@foreach($reorderAlerts as $alert)<a href="{{ route('parts.show',$alert->spare_part_id) }}" class="text-xs bg-white border border-amber-200 text-amber-900 rounded px-3 py-2">{{ $alert->sku }}: {{ $alert->current_stock }} / {{ $alert->reorder_level }}</a>@endforeach</div>
 </div>
 @endif
 <form method="GET" class="flex flex-wrap gap-3 bg-white border p-4 rounded-xl"><input name="q" value="{{ request('q') }}" placeholder="Name or SKU" class="rounded border-slate-300 text-sm"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="low_stock" value="1" @checked(request('low_stock'))> Low stock only</label><button class="px-4 py-2 bg-slate-800 text-white rounded text-sm">Filter</button></form>
 <div class="overflow-x-auto bg-white border rounded-xl"><table class="w-full text-sm"><thead class="bg-slate-100 text-left"><tr><th class="p-3">SKU</th><th class="p-3">Part</th><th class="p-3">Category</th><th class="p-3 text-right">Stock</th><th class="p-3 text-right">Reorder at</th><th class="p-3 text-right">Unit cost (৳)</th><th class="p-3">Alert</th></tr></thead><tbody>
 @forelse($parts as $part)<tr class="border-t"><td class="p-3 font-mono"><a href="{{ route('parts.show',$part) }}" class="text-fleet-600 underline">{{ $part->sku }}</a></td><td class="p-3">{{ $part->name }}</td><td class="p-3">{{ $part->category }}</td><td class="p-3 text-right">{{ $part->stock_quantity }} {{ $part->unit }}</td><td class="p-3 text-right">{{ $part->reorder_level }}</td><td class="p-3 text-right">{{ number_format($part->unit_cost,2) }}</td><td class="p-3">@if($part->isLowStock())<span class="text-red-700 font-semibold">Reorder</span>@else<span class="text-emerald-700">OK</span>@endif</td></tr>
 @empty<tr><td colspan="7" class="p-6 text-center text-slate-500">No spare parts yet.</td></tr>@endforelse</tbody></table></div>{{ $parts->links() }}
</div>
@endsection
