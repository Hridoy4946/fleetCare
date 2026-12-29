@extends('layouts.app')
@section('title', 'Tire lifecycle')
@section('page-title', 'Tire Lifecycle & Tread Tracking')
@section('content')

<div class="space-y-5">
<div class="p-5 bg-white border rounded-xl">
<h2 class="font-bold mb-3">Register a serialized tire</h2>
<p class="text-sm text-slate-600 mb-4">Track each physical tire separately. Its purchase cost posts once on first installation. Do not also issue this same tire through spare parts inventory.</p>
@if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
<form method="POST" action="{{ route('tires.store') }}" class="grid md:grid-cols-3 gap-4">@csrf
@foreach(['serial'=>'Serial / asset tag','brand'=>'Brand','size'=>'Size'] as $field=>$label)
<label>{{ $label }}<input required name="{{ $field }}" value="{{ old($field) }}" maxlength="{{ $field==='size' ? 50 : 80 }}" class="w-full border rounded p-2"></label>
@endforeach
<label>Purchase cost (BDT)<input required type="number" name="purchase_cost" min="0" max="1000000" step="0.01" value="{{ old('purchase_cost',0) }}" class="w-full border rounded p-2"></label>
<label>Initial tread (mm)<input required type="number" name="tread_mm" min="0" max="30" step="0.01" value="{{ old('tread_mm',8) }}" class="w-full border rounded p-2"></label>
<label>Replacement threshold (mm)<input required type="number" name="minimum_tread_mm" min="0.1" max="10" step="0.01" value="{{ config('maintenance.minimum_tread_mm',1.6) }}" class="w-full border rounded p-2"></label>
<button class="bg-blue-700 text-white p-2 rounded">Register tire</button>
</form>
@endif</div>
@forelse($tires as $tire)
<div class="p-5 bg-white border rounded-xl">
<div class="flex justify-between gap-3"><div><h2 class="font-bold">{{ $tire->serial }} · {{ $tire->brand }} · {{ $tire->size }}</h2><p>{{ $tire->status }} @if($tire->vehicle_id) · {{ optional($vehicles->first(fn($v)=>(string)$v->getKey()===(string)$tire->vehicle_id))->plate_number ?? $tire->vehicle_id }} · {{ $tire->position }} @endif</p></div>
<div class="text-right"><strong>{{ $tire->tread_mm }} mm</strong><p class="{{ $tire->replacement_required ? 'text-red-700' : 'text-emerald-700' }}">{{ $tire->replacement_required ? 'Replacement required' : 'Above replacement threshold' }}</p></div></div>
<a href="{{ route('tires.index',['history'=>(string)$tire->getKey()]) }}" class="text-blue-700 text-sm">View full history</a>
<p class="text-sm text-slate-600 mt-2">Recorded distance: {{ number_format((float)$tire->distance_km + ($tire->status==='Installed' ? max(0,(float)$tire->last_odometer_km-(float)$tire->installed_odometer_km) : 0),1) }} km · Purchase: BDT {{ number_format($tire->purchase_cost,2) }}</p>
@if($tire->status!=='Retired')
<details class="mt-3"><summary class="text-blue-700 cursor-pointer">Record installation, rotation, inspection or removal</summary>
<p class="my-3 text-sm text-slate-600">Rotation swaps with the tire in the destination position. To replace a tire, remove and retire it, then install a different tire. Enter the vehicle's current odometer. Costs are additional labor/service charges.</p>
@if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
<form method="POST" action="{{ route('tires.change',$tire) }}" class="grid md:grid-cols-3 gap-3">@csrf
<input type="hidden" name="request_id" value="{{ (string) Illuminate\Support\Str::uuid() }}">
<label>Action<select name="action" class="w-full border p-2 rounded">@foreach(($tire->status==='Installed' ? ['inspect','rotate','remove'] : ['install','inspect','retire']) as $action)<option value="{{ $action }}">{{ ucfirst($action) }}</option>@endforeach</select></label>
<label>Vehicle (installation)<select name="vehicle_id" class="w-full border p-2 rounded"><option value="">Choose vehicle</option>@foreach($vehicles as $v)<option value="{{ $v->getKey() }}" @selected((string)$tire->vehicle_id===(string)$v->getKey())>{{ $v->plate_number }} · {{ number_format($v->odometer_km) }} km</option>@endforeach</select></label>
<label>Destination position<select name="position" class="w-full border p-2 rounded"><option value="">Choose position</option>@foreach($positions as $position)<option @selected($position===$tire->position)>{{ $position }}</option>@endforeach</select></label>
<label>Odometer (km)<input required name="odometer_km" type="number" min="0" max="10000000" step="0.1" value="{{ $tire->last_odometer_km ?? 0 }}" class="w-full border p-2 rounded"></label>
<label>Measured tread (mm)<input required name="tread_mm" type="number" min="0" max="30" step="0.01" value="{{ $tire->tread_mm }}" class="w-full border p-2 rounded"></label>
<label>Service charge (BDT)<input required name="service_cost" type="number" min="0" max="1000000" step="0.01" value="0" class="w-full border p-2 rounded"></label>
<label class="md:col-span-3">Notes<input name="notes" maxlength="1000" class="w-full border p-2 rounded"></label>
<button class="bg-blue-700 text-white p-2 rounded">Record tire event</button>
</form>
@endif</details>@endif
</div>
@empty<p>No tires registered yet.</p>@endforelse
{{ $tires->links() }}
<div class="bg-white p-5 border rounded-xl overflow-x-auto"><h2 class="font-bold mb-3">Tire event history</h2>
@if(request('history'))<p class="mb-3 text-sm">Filtered by tire, including rotations where it was the swap partner. <a href="{{ route('tires.index') }}" class="text-blue-700">Show all</a></p>@endif
<table class="w-full text-sm"><thead><tr class="text-left bg-slate-100"><th class="p-2">Date</th><th>Tire</th><th>Action</th><th>Position</th><th>Odometer</th><th>Tread</th><th>Posted cost</th></tr></thead><tbody>
@forelse($events as $event)<tr class="border-b"><td class="p-2">{{ $event->created_at?->format('d M Y H:i') }}</td><td>{{ $event->serial }}</td><td>{{ ucfirst($event->action) }}</td><td>{{ $event->position_before ?? 'Stored' }} → {{ $event->position_after ?? 'Stored' }}</td><td>{{ number_format($event->odometer_km,1) }}</td><td>{{ $event->tread_mm }} mm</td><td>BDT {{ number_format($event->posted_cost,2) }}</td></tr>@empty<tr><td colspan="7" class="p-3">No events yet.</td></tr>@endforelse
</tbody></table>{{ $events->links() }}</div></div>
@endsection
