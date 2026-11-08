@extends('layouts.app')
@section('title',$tire->serial_number)
@section('page-title','Tire '.$tire->serial_number)
@section('content')
@php $canWrite=in_array(auth()->user()->role,['fleet_manager','maintenance_staff']); @endphp
<div class="space-y-5">
 <div class="bg-white rounded-xl border p-5 grid md:grid-cols-3 gap-4 text-sm">
  <div><p class="text-slate-500">Brand & size</p><p class="font-semibold">{{ $tire->brand }} {{ $tire->size }}</p></div>
  <div><p class="text-slate-500">Lifecycle status</p><p class="font-semibold">{{ $tire->status }}</p></div>
  <div><p class="text-slate-500">Vehicle & position</p><p class="font-semibold">{{ $tire->vehicle?->plate_number??'—' }} / {{ $tire->position??'—' }}</p></div>
  <div><p class="text-slate-500">Current tread</p><p class="font-semibold">{{ $tire->current_tread_mm===null?'Not measured':$tire->current_tread_mm.' mm' }}</p></div>
  <div><p class="text-slate-500">Safety minimum</p><p class="font-semibold">{{ $tire->min_tread_mm }} mm</p></div>
  <div><p class="text-slate-500">Replacement warning</p><p class="font-semibold {{ $tire->replacement_required?'text-red-700':'text-emerald-700' }}">{{ $tire->replacement_required?'REPLACE TIRE':'None' }}</p></div>
  <div><p class="text-slate-500">Purchase cost</p><p class="font-semibold">৳{{ number_format($tire->purchase_cost,2) }}</p></div>
 </div>
 @if($canWrite && $tire->status!=='Retired')
 <div class="grid md:grid-cols-2 gap-4">
  @if($tire->status==='In Stock')<div class="bg-white border p-5 rounded-xl"><h2 class="font-semibold mb-3">Install tire</h2><form action="{{ route('tires.install',$tire) }}" method="POST" class="space-y-3">@csrf<label class="block text-sm">Vehicle<select required name="vehicle_id" class="mt-1 w-full rounded border-slate-300"><option value="">Select vehicle</option>@foreach($vehicles as $vehicle)<option value="{{ $vehicle->getKey() }}">{{ $vehicle->plate_number }}</option>@endforeach</select></label><label class="block text-sm">Position<select required name="position" class="mt-1 w-full rounded border-slate-300"><option value="">Select</option>@foreach($positions as $position)<option>{{ $position }}</option>@endforeach</select></label><button class="px-4 py-2 bg-fleet-600 text-white rounded">Install Tire</button></form></div>@endif
  @if($tire->status==='Installed')<div class="bg-white border p-5 rounded-xl"><h2 class="font-semibold mb-3">Rotate tire position</h2><form action="{{ route('tires.rotate',$tire) }}" method="POST" class="space-y-3">@csrf<label class="block text-sm">New position<select required name="position" class="mt-1 w-full rounded border-slate-300"><option value="">Select</option>@foreach($positions as $position)<option @disabled($tire->position===$position)>{{ $position }}</option>@endforeach</select></label><button class="px-4 py-2 bg-fleet-600 text-white rounded">Save Rotation</button></form></div>@endif
  <div class="bg-white border p-5 rounded-xl"><h2 class="font-semibold mb-3">Tread depth inspection</h2><form action="{{ route('tires.tread',$tire) }}" method="POST" class="space-y-3">@csrf<label class="block text-sm">Depth (mm)<input type="number" name="depth_mm" required min="0" max="30" step="0.1" class="mt-1 w-full rounded border-slate-300"></label><label class="block text-sm">Inspector notes<input name="notes" class="mt-1 w-full rounded border-slate-300"></label><button class="px-4 py-2 bg-fleet-600 text-white rounded">Record Inspection</button></form></div>
  <div class="bg-white border p-5 rounded-xl md:col-span-2"><h2 class="font-semibold mb-3">Retire tire</h2><p class="text-sm text-slate-500 mb-3">If installed, the tire's purchase cost is allocated once to its vehicle maintenance total. This action cannot be reversed.</p><form action="{{ route('tires.retire',$tire) }}" method="POST" class="flex gap-3 flex-wrap" onsubmit="return confirm('Permanently retire this tire?')">@csrf<input name="reason" placeholder="Reason (required)" required class="rounded border-slate-300 flex-1"><button class="px-4 py-2 bg-red-700 text-white rounded">Retire Tire</button></form></div>
 </div>
 @endif
 <div class="grid md:grid-cols-2 gap-4">
  <div class="bg-white border rounded-xl p-5"><h2 class="font-semibold mb-4">Installations & rotations</h2><ul class="space-y-3 text-sm">@forelse($tire->rotation_history??[] as $event)<li class="border-l-2 pl-3 border-fleet-500"><strong>{{ ucfirst($event['event']) }}</strong> — {{ $event['from']??'stock' }} → {{ $event['to']??'retired' }}<p class="text-xs text-slate-500">{{ $event['at'] }}</p></li>@empty<li class="text-slate-500">No position history.</li>@endforelse</ul></div>
  <div class="bg-white border rounded-xl p-5"><h2 class="font-semibold mb-4">Tread inspection history</h2><ul class="space-y-3 text-sm">@forelse($tire->tread_history??[] as $event)<li class="border-l-2 pl-3 border-fleet-500"><strong>{{ $event['depth_mm'] }} mm</strong> · {{ $event['notes']??'' }}<p class="text-xs text-slate-500">{{ $event['at'] }}{{ isset($event['odometer_km'])?' / '.$event['odometer_km'].' km':'' }}</p></li>@empty<li class="text-slate-500">No readings recorded.</li>@endforelse</ul></div>
 </div>
</div>
@endsection
