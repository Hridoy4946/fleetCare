@extends('layouts.app')
@section('page-title','Reorder Alerts')
@section('content')

<div class="space-y-4"><p>{{ $parts->count() }} active parts are at or below their reorder level. Receive stock on the inventory page to resolve an alert.</p><a class="text-blue-700" href="{{ route('inventory.index') }}">Open inventory →</a>
@forelse($parts as $p)<div class="bg-white rounded-xl border p-5"><h2 class="font-bold">{{ $p->sku }} · {{ $p->name }}</h2><p class="text-red-700 my-2">Stock {{ $p->quantity_in_stock }} {{ $p->unit }} · Reorder level {{ $p->reorder_level }} · {{ $p->location }}</p>
@if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
<form method="POST" action="{{ route('inventory.update',$p->getKey()) }}" class="grid md:grid-cols-4 gap-3">@csrf @method('PUT')
<label>Reorder level<input required type="number" name="reorder_level" min="0" step="{{ $p->unit==='litre' ? '0.001' : '1' }}" value="{{ $p->reorder_level }}" class="border w-full p-2"></label>
<label>Catalog unit cost (BDT)<input required type="number" name="unit_cost" min="0" step="0.01" value="{{ $p->unit_cost }}" class="border w-full p-2"></label>
<label>Warehouse location<input name="location" maxlength="100" value="{{ $p->location }}" class="border w-full p-2"></label><button class="bg-blue-700 text-white p-2 rounded">Update catalog</button></form>
@endif</div>@empty<div class="bg-emerald-50 p-5 rounded border">All active parts are above their reorder level.</div>@endforelse</div>
@endsection
