@extends('layouts.app')
@section('page-title', 'Maintenance Alerts & Schedules')
@section('content')

<p class="mb-4">Warnings begin at 90% of the mileage or time interval. Dispatch is blocked after {{ config('maintenance.grace_km') }} km or {{ config('maintenance.grace_days') }} days beyond the due threshold. Either limit can block dispatch.</p>
@foreach($rows as $row)
@php($v = $row['vehicle'])
<div class="bg-white rounded border p-5 mb-4">
<h2 class="font-bold">{{ $v->plate_number }} — {{ $v->odometer_km }} km</h2>
<p class="my-2 {{ $row['alert']['blocked'] ? 'text-red-700' : 'text-amber-700' }}">{{ implode(' · ', $row['alert']['messages']) ?: 'No active warning. Configure missing schedules below.' }}</p>
@if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
<form method="POST" action="{{ route('maintenance-alerts.schedule', $v->getKey()) }}" class="grid md:grid-cols-4 gap-3">
@csrf @method('PUT')
<label>Last service km<input class="border p-2 w-full" name="last_service_km" type="number" min="0" step="0.1" value="{{ $v->last_service_km }}" required></label>
<label>Next service km<input class="border p-2 w-full" name="next_service_km" type="number" min="0" step="0.1" value="{{ $v->next_service_km }}" required></label>
<label>Last service date<input class="border p-2 w-full" name="last_service_at" type="date" value="{{ $v->last_service_at?->format('Y-m-d') }}" required></label>
<label>Next service date<input class="border p-2 w-full" name="next_service_at" type="date" value="{{ $v->next_service_at?->format('Y-m-d') }}" required></label>
<button class="bg-blue-700 text-white rounded p-2">Save schedule</button>
</form>
@endif</div>
@endforeach
@endsection
