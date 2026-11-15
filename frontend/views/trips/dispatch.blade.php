@extends('layouts.app')

@section('title', 'Trip Dispatch')
@section('page-title', 'Dispatch Vehicle')

@section('content')
@include('partials.module-errors')
<div class="max-w-xl bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200">
    <form method="POST" action="{{ route('trips.store-dispatch') }}" class="space-y-4">
        @csrf
        <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Vehicle *</label>
            <select name="vehicle_id" required class="w-full border rounded-lg px-3 py-2 text-sm">
                <option value="">Select Vehicle</option>
                @foreach($vehicles as $v)
                <option value="{{ $v->getKey() }}">{{ $v->plate_number }} ({{ $v->make }} {{ $v->model }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Driver *</label>
            <select name="driver_id" required class="w-full border rounded-lg px-3 py-2 text-sm">
                <option value="">Select Driver</option>
                @foreach($drivers as $d)
                <option value="{{ $d->getKey() }}">{{ optional($d->user)->name }} ({{ $d->license_number }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Scheduled Departure *</label>
            <input type="datetime-local" name="scheduled_time" required class="w-full border rounded-lg px-3 py-2 text-sm" />
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Purpose *</label>
            <input type="text" name="purpose" required placeholder="Trip Purpose" class="w-full border rounded-lg px-3 py-2 text-sm" />
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Origin *</label>
                <input type="text" name="route_details[origin]" required class="w-full border rounded-lg px-3 py-2 text-sm" />
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Destination *</label>
                <input type="text" name="route_details[destination]" required class="w-full border rounded-lg px-3 py-2 text-sm" />
            </div>
        </div>
        <div class="pt-4 flex gap-3">
            <button type="submit" class="px-5 py-2 bg-emerald-600 text-white rounded-lg text-sm font-semibold">Confirm Dispatch</button>
            <a href="{{ route('trips.index') }}" class="px-4 py-2 text-sm text-slate-600">Cancel</a>
        </div>
    </form>
</div>
@endsection

