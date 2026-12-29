@extends('layouts.app')

@section('title', 'Expiry Alerts')
@section('page-title', 'Expiry Alerts')

@section('content')
<div class="space-y-6">
    <p class="text-sm text-slate-600">
        Expired documents and documents expiring within the next 60 days.
        Missing expiry dates are not included.
    </p>

    @foreach([
        ['Vehicle insurance', $expiringInsurance, 'insurance_expiry'],
        ['Driver licenses', $expiringLicenses, 'license_expiry'],
        ['Driver medical clearance', $expiringMedical, 'medical_clearance_expiry']
    ] as [$heading, $records, $field])
        <section class="bg-white border rounded-lg p-5">
            <h2 class="font-semibold mb-4">{{ $heading }}</h2>
            <x-data-table :headers="['Vehicle / Driver', 'Expiry date', 'Status']">
                @forelse($records as $record)
                    @php
                        $expiry = \Illuminate\Support\Carbon::parse($record->{$field})->startOfDay();
                        $days = (int) now()->startOfDay()->diffInDays($expiry, false);
                    @endphp
                    <tr class="text-sm">
                        <td class="px-4 py-3">
                            {{ $record->plate_number ?? $record->name ?? $record->getKey() }}
                        </td>
                        <td class="px-4 py-3">{{ $expiry->format('d M Y') }}</td>
                        <td class="px-4 py-3">
                            @if($days < 0)
                                <span class="text-red-700">Expired {{ abs($days) }} days ago</span>
                            @elseif($days === 0)
                                <span class="text-amber-700">Expires today</span>
                            @else
                                Expires in {{ $days }} days
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="px-4 py-4">No expiry alerts.</td></tr>
                @endforelse
            </x-data-table>
        </section>
    @endforeach

    <section class="bg-white border rounded-lg p-5">
        <h2 class="font-semibold mb-4">Maintenance due / overdue</h2>
        @forelse($overdueVehicles as $vehicle)
            <div class="border-b py-3">
                <strong>{{ $vehicle->plate_number }}</strong>
                <span> — Odometer: {{ number_format($vehicle->odometer_km, 1) }} km</span>
            </div>
        @empty
            <p>No vehicles currently due for maintenance.</p>
        @endforelse
        <a href="{{ url('/maintenance-alerts') }}" class="text-blue-700 inline-block mt-4">
            View maintenance schedules
        </a>
    </section>
</div>
@endsection