@extends('layouts.app')
@section('title',$vendor->exists?'Edit Vendor':'New Vendor')
@section('page-title',$vendor->exists?'Edit Vendor':'Register Vendor')
@section('content')
<form method="POST" action="{{ $vendor->exists ? route('vendors.update',$vendor) : route('vendors.store') }}" class="max-w-4xl bg-white rounded-xl p-6 border space-y-5">@csrf @if($vendor->exists)@method('PUT')@endif
 <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
  <label class="text-sm font-medium">Vendor name *<input required name="name" value="{{ old('name',$vendor->name) }}" class="mt-1 w-full rounded border-slate-300" maxlength="120"></label>
  <label class="text-sm font-medium">Category *<select name="category" required class="mt-1 w-full rounded border-slate-300"><option value="">Choose</option>@foreach($categories as $cat)<option value="{{ $cat }}" @selected(old('category',$vendor->category)===$cat)>{{ $cat }}</option>@endforeach</select></label>
  <label class="text-sm font-medium">Contact person<input name="contact_person" value="{{ old('contact_person',$vendor->contact_person) }}" class="mt-1 w-full rounded border-slate-300"></label>
  <label class="text-sm font-medium">Phone *<input required name="phone" value="{{ old('phone',$vendor->phone) }}" class="mt-1 w-full rounded border-slate-300"></label>
  <label class="text-sm font-medium">Email<input type="email" name="email" value="{{ old('email',$vendor->email) }}" class="mt-1 w-full rounded border-slate-300"></label>
  <label class="text-sm font-medium">Address<input name="address" value="{{ old('address',$vendor->address) }}" class="mt-1 w-full rounded border-slate-300"></label>
 </div>
 <label class="block text-sm font-medium">Notes<textarea name="notes" class="mt-1 w-full rounded border-slate-300">{{ old('notes',$vendor->notes) }}</textarea></label>
 @if($vendor->exists)<label class="flex gap-2 text-sm"><input type="checkbox" name="active" value="1" @checked(old('active',$vendor->active))> Active vendor</label>@endif
 <div class="flex gap-3"><button class="bg-fleet-600 text-white px-5 py-2 rounded">Save Vendor</button><a class="px-5 py-2 rounded border" href="{{ route('vendors.index') }}">Cancel</a></div>
</form>
@endsection
