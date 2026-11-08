@extends('layouts.app')
@section('title','Vendors')
@section('page-title','Vendors & Repair Shops')
@section('content')
<div class="space-y-5">
 <div class="flex flex-wrap items-center justify-between gap-3">
  <p class="text-sm text-slate-600">Vendor performance is calculated from completed work orders (quality 40%, on-time 30%, invoice accuracy 30%).</p>
  @if(in_array(auth()->user()->role,['fleet_manager','maintenance_staff']))<a href="{{ route('vendors.create') }}" class="px-4 py-2 bg-fleet-600 text-white rounded-lg text-sm">+ Add Vendor</a>@endif
 </div>
 <form class="flex flex-wrap gap-3 bg-white p-4 rounded-xl border" method="GET">
  <input name="q" value="{{ request('q') }}" class="rounded border-slate-300 text-sm" placeholder="Search vendor name" />
  <select name="category" class="rounded border-slate-300 text-sm"><option value="">All categories</option>@foreach($categories as $category)<option @selected(request('category')===$category)>{{ $category }}</option>@endforeach</select>
  <button class="px-4 py-2 rounded bg-slate-800 text-white text-sm">Filter</button>
 </form>
 <div class="bg-white rounded-xl border overflow-x-auto">
 <table class="w-full text-sm text-left"><thead class="bg-slate-100 text-slate-600"><tr><th class="px-4 py-3">Name</th><th class="px-4 py-3">Category</th><th class="px-4 py-3">Contact</th><th class="px-4 py-3">Jobs</th><th class="px-4 py-3">Score</th><th class="px-4 py-3">Status</th></tr></thead><tbody>
 @forelse($vendors as $vendor)<tr class="border-t"><td class="px-4 py-3"><a class="font-semibold text-fleet-700 hover:underline" href="{{ route('vendors.show',$vendor) }}">{{ $vendor->name }}</a></td><td class="px-4 py-3">{{ $vendor->category }}</td><td class="px-4 py-3">{{ $vendor->phone }}</td><td class="px-4 py-3">{{ $vendor->jobs_completed ?? 0 }}</td><td class="px-4 py-3 font-semibold">{{ $vendor->score===null ? 'Not rated' : number_format($vendor->score,1).'/100' }}</td><td class="px-4 py-3">{{ $vendor->active ? 'Active' : 'Inactive' }}</td></tr>
 @empty<tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No vendors found.</td></tr>@endforelse
 </tbody></table></div>{{ $vendors->links() }}
</div>
@endsection
