@extends('layouts.app')
@section('title',$order->exists?'Edit Work Order':'Create Work Order')
@section('page-title',$order->exists?'Edit Work Order':'Open Work Order')
@section('content')
@php $initialParts = old('parts_planned', $order->parts_planned ?? []); @endphp
<form method="POST" action="{{ $order->exists ? route('maintenance.update',$order) : route('maintenance.store') }}" class="max-w-5xl bg-white border rounded-xl p-6 space-y-5" x-data="{ parts: @js($initialParts) }">
 @csrf @if($order->exists)@method('PUT')@endif
 <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
  <label class="text-sm font-medium">Vehicle *<select name="vehicle_id" required class="mt-1 w-full rounded border-slate-300"><option value="">Choose vehicle</option>@foreach($vehicles as $vehicle)<option value="{{ $vehicle->getKey() }}" @selected(old('vehicle_id',$order->vehicle_id)===(string)$vehicle->getKey())>{{ $vehicle->plate_number }} ({{ $vehicle->odometer_km }} km)</option>@endforeach</select></label>
  <label class="text-sm font-medium">Service type *<select name="scope" required class="mt-1 w-full rounded border-slate-300"><option value="">Choose</option>@foreach($scopes as $scope)<option @selected(old('scope',$order->scope)===$scope)>{{ $scope }}</option>@endforeach</select></label>
  <label class="text-sm font-medium">Preferred vendor (final assignment in work-order details)<select name="vendor_id" class="mt-1 w-full rounded border-slate-300"><option value="">Unassigned</option>@foreach($vendors as $vendor)<option value="{{ $vendor->getKey() }}" @selected(old('vendor_id',$order->vendor_id)===(string)$vendor->getKey())>{{ $vendor->name }} @if($vendor->score!==null) — {{ $vendor->score }}/100 @endif</option>@endforeach</select></label>
  <label class="text-sm font-medium">Scheduled date<input type="date" name="scheduled_date" class="mt-1 w-full rounded border-slate-300" value="{{ old('scheduled_date',$order->scheduled_date?->format('Y-m-d')) }}"></label>
  <label class="text-sm font-medium">Promised completion date<input type="date" name="promised_completion_date" class="mt-1 w-full rounded border-slate-300" value="{{ old('promised_completion_date',$order->promised_completion_date?->format('Y-m-d')) }}"></label>
  <label class="text-sm font-medium">Estimated total cost (৳)<input type="number" step="0.01" min="0" name="estimated_cost" class="mt-1 w-full rounded border-slate-300" value="{{ old('estimated_cost',$order->estimated_cost) }}"></label>
  <label class="text-sm font-medium">Estimated labor cost (৳)<input type="number" step="0.01" min="0" name="labor_cost" class="mt-1 w-full rounded border-slate-300" value="{{ old('labor_cost',$order->labor_cost??0) }}"></label>
 </div>
 <label class="block text-sm font-medium">Service description *<textarea required name="description" rows="3" class="mt-1 w-full rounded border-slate-300">{{ old('description',$order->description) }}</textarea></label>
 <div class="border rounded-lg p-4 space-y-3"><div class="flex items-center justify-between"><h2 class="font-semibold">Parts needed for this work order</h2><button type="button" @click="parts.push({spare_part_id:'',qty:1})" class="px-3 py-1 text-sm rounded border text-fleet-700">+ Add Part</button></div>
  <p class="text-xs text-slate-500">Parts are reserved as a plan now and actually deducted only on completion. Available stock is checked again at completion.</p>
  <template x-for="(row,i) in parts" :key="i"><div class="flex flex-wrap gap-2 items-center"><select required x-model="row.spare_part_id" :name="`parts_planned[${i}][spare_part_id]`" class="rounded border-slate-300 flex-1 min-w-48 text-sm"><option value="">Select spare part</option>@foreach($parts as $part)<option value="{{ $part->getKey() }}">{{ $part->sku }} — {{ $part->name }} ({{ $part->stock_quantity }} {{ $part->unit }} available)</option>@endforeach</select><input type="number" required min="1" x-model.number="row.qty" :name="`parts_planned[${i}][qty]`" class="w-24 rounded border-slate-300 text-sm" aria-label="Quantity"><button type="button" @click="parts.splice(i,1)" class="text-red-700 text-sm px-2">Remove</button></div></template>
  <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="no_parts_required" value="1" @checked(old('no_parts_required',$order->no_parts_required))> No parts required for this service</label>
 </div>
 <label class="block text-sm font-medium">Notes<textarea name="notes" class="mt-1 w-full rounded border-slate-300">{{ old('notes',$order->notes) }}</textarea></label>
 <div class="flex gap-3"><button class="bg-fleet-600 text-white rounded px-5 py-2">{{ $order->exists?'Save Changes':'Open Work Order' }}</button><a href="{{ route('maintenance.index') }}" class="px-5 py-2 rounded border">Cancel</a></div>
</form>
@endsection
