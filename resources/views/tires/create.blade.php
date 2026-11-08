@extends('layouts.app')
@section('title','Register Tire')
@section('page-title','Register New Tire')
@section('content')
<form method="POST" action="{{ route('tires.store') }}" class="bg-white p-6 rounded-xl border max-w-3xl space-y-5">@csrf
 <div class="grid md:grid-cols-2 gap-4">
  <label class="text-sm font-medium">Serial number *<input name="serial_number" required value="{{ old('serial_number') }}" class="mt-1 w-full rounded border-slate-300"></label>
  <label class="text-sm font-medium">Brand *<input name="brand" required value="{{ old('brand') }}" class="mt-1 w-full rounded border-slate-300"></label>
  <label class="text-sm font-medium">Size *<input name="size" required value="{{ old('size') }}" placeholder="205/75R16" class="mt-1 w-full rounded border-slate-300"></label>
  <label class="text-sm font-medium">Purchase price (৳) *<input type="number" name="purchase_cost" min="0" step="0.01" required value="{{ old('purchase_cost') }}" class="mt-1 w-full rounded border-slate-300"></label>
  <label class="text-sm font-medium">Purchased on<input type="date" name="purchase_date" value="{{ old('purchase_date') }}" class="mt-1 w-full rounded border-slate-300"></label>
  <label class="text-sm font-medium">Current tread depth (mm)<input type="number" min="0" max="30" step="0.1" name="current_tread_mm" value="{{ old('current_tread_mm') }}" class="mt-1 w-full rounded border-slate-300"></label>
  <label class="text-sm font-medium">Minimum safe tread depth (mm) *<input type="number" name="min_tread_mm" min="1" max="20" step="0.1" required value="{{ old('min_tread_mm',config('fleetcare.min_tread_mm')) }}" class="mt-1 w-full rounded border-slate-300"></label>
 </div>
 <label class="block text-sm font-medium">Notes<textarea name="notes" class="mt-1 w-full rounded border-slate-300">{{ old('notes') }}</textarea></label>
 <p class="text-sm text-slate-500">Tires start as <strong>In Stock</strong>. Choose a vehicle after registration.</p>
 <div class="flex gap-3"><button class="bg-fleet-600 text-white px-5 py-2 rounded">Register Tire</button><a href="{{ route('tires.index') }}" class="border px-5 py-2 rounded">Cancel</a></div>
</form>
@endsection
