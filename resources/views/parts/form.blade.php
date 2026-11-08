@extends('layouts.app')
@section('title',$part->exists?'Edit Part':'Register Part')
@section('page-title',$part->exists?'Edit Spare Part':'Register Spare Part')
@section('content')
<form method="POST" action="{{ $part->exists ? route('parts.update',$part) : route('parts.store') }}" class="max-w-4xl space-y-5 bg-white border rounded-xl p-6">@csrf @if($part->exists)@method('PUT')@endif
 <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
  <label class="text-sm font-medium">SKU *<input name="sku" required value="{{ old('sku',$part->sku) }}" class="mt-1 w-full rounded border-slate-300"></label>
  <label class="text-sm font-medium">Part name *<input name="name" required value="{{ old('name',$part->name) }}" class="mt-1 w-full rounded border-slate-300"></label>
  <label class="text-sm font-medium">Category *<select name="category" required class="mt-1 w-full rounded border-slate-300"><option value="">Select category</option>@foreach($categories as $cat)<option value="{{ $cat }}" @selected(old('category',$part->category)===$cat)>{{ $cat }}</option>@endforeach</select></label>
  <label class="text-sm font-medium">Unit *<input name="unit" required placeholder="piece, litre, set" value="{{ old('unit',$part->unit) }}" class="mt-1 w-full rounded border-slate-300"></label>
  <label class="text-sm font-medium">Unit cost (৳) *<input type="number" step="0.01" min="0" name="unit_cost" required value="{{ old('unit_cost',$part->unit_cost) }}" class="mt-1 w-full rounded border-slate-300"></label>
  <label class="text-sm font-medium">Reorder threshold *<input type="number" min="0" name="reorder_level" required value="{{ old('reorder_level',$part->reorder_level??5) }}" class="mt-1 w-full rounded border-slate-300"></label>
 </div><p class="text-xs text-slate-500">Current stock is changed only by receipts or work-order consumption; you cannot overwrite it here.</p>
 <label class="block text-sm font-medium">Notes<textarea name="notes" class="mt-1 w-full rounded border-slate-300">{{ old('notes',$part->notes) }}</textarea></label>
 @if($part->exists)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="active" value="1" @checked(old('active',$part->active))> Active SKU</label>@endif
 <div class="flex gap-3"><button class="bg-fleet-600 text-white px-5 py-2 rounded">Save</button><a class="px-5 py-2 border rounded" href="{{ route('parts.index') }}">Cancel</a></div>
</form>
@endsection
