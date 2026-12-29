{{-- Feature 13 — Incident log. Managers: investigation console. Drivers: their own reports. --}}
@extends('layouts.app')

@section('title', $isManager ? 'Incident Console' : 'My Incident Reports')
@section('page-title', $isManager ? 'Incident Investigation Console' : 'My Incident Reports')

@section('content')
@use('App\Models\Incident')
@php
    $plate  = fn ($vehicleId) => $vehicles->get((string) $vehicleId)?->plate_number ?? 'Unknown vehicle';
    $select = 'mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-fleet-500';
@endphp

@if ($isManager)
    {{-- =============================================================
         FLEET MANAGER CONSOLE (desktop-first)
    ============================================================= --}}
    <div class="space-y-6">

        {{-- Workload --}}
        <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
            <x-stat-card label="Open" :value="$counts['open']" :color="$counts['open'] > 0 ? 'blue' : 'slate'" subtext="Waiting for a manager" />
            <x-stat-card label="Under investigation" :value="$counts['under_investigation']" color="purple" />
            <x-stat-card label="Severe or critical" :value="$counts['critical_active']" :color="$counts['critical_active'] > 0 ? 'red' : 'slate'" subtext="Not yet closed" />
            <x-stat-card label="Closed this month" :value="$counts['closed_this_month']" color="green" />
        </div>

        {{-- Filters --}}
        <div class="space-y-4 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="inline-flex rounded-lg bg-slate-100 p-1 text-sm font-semibold" role="group" aria-label="Status">
                    @foreach (['' => 'All'] + Incident::STATUSES as $value => $label)
                        @php $active = ($filters['status'] ?? '') === $value; @endphp
                        <a href="{{ request()->fullUrlWithQuery(['status' => $value ?: null, 'page' => null]) }}"
                           class="rounded-md px-3 py-1.5 transition {{ $active ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800' }}"
                           @if ($active) aria-current="true" @endif>{{ $label }}</a>
                    @endforeach
                </div>
                <a href="{{ route('fleet.incidents.create') }}"
                   class="inline-flex items-center gap-2 rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-red-700">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    Log incident
                </a>
            </div>

            <form method="GET" action="{{ route('fleet.incidents.index') }}" class="flex flex-wrap items-end gap-4">
                @if (! empty($filters['status']))
                    <input type="hidden" name="status" value="{{ $filters['status'] }}">
                @endif
                <div class="min-w-[10rem]">
                    <label for="f-severity" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Severity</label>
                    <select id="f-severity" name="severity" class="{{ $select }}">
                        <option value="">Any</option>
                        @foreach (Incident::SEVERITIES as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['severity'] ?? null) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-[10rem]">
                    <label for="f-category" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Type</label>
                    <select id="f-category" name="category" class="{{ $select }}">
                        <option value="">Any</option>
                        @foreach (Incident::CATEGORIES as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['category'] ?? null) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-[12rem]">
                    <label for="f-vehicle" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Vehicle</label>
                    <select id="f-vehicle" name="vehicle_id" class="{{ $select }}">
                        <option value="">All vehicles</option>
                        @foreach ($vehicles as $id => $vehicle)
                            <option value="{{ $id }}" @selected(($filters['vehicle_id'] ?? null) === $id)>{{ $vehicle->plate_number }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="rounded-lg bg-fleet-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-fleet-700">Apply</button>
                    <a href="{{ route('fleet.incidents.index') }}" class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-600 ring-1 ring-slate-300 hover:bg-slate-50">Reset</a>
                </div>
            </form>
        </div>

        {{-- Incident table --}}
        <section class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-slate-200">
            <div class="border-b border-slate-200 px-5 py-3">
                <h2 class="text-sm font-semibold text-slate-800">
                    Incidents <span class="font-normal text-slate-500">· {{ number_format($incidents->total()) }}</span>
                </h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th scope="col" class="px-4 py-3">Reference</th>
                            <th scope="col" class="px-4 py-3">Severity</th>
                            <th scope="col" class="px-4 py-3">Type</th>
                            <th scope="col" class="px-4 py-3">Vehicle</th>
                            <th scope="col" class="px-4 py-3">Driver</th>
                            <th scope="col" class="px-4 py-3">Occurred</th>
                            <th scope="col" class="px-4 py-3">Location</th>
                            <th scope="col" class="px-4 py-3">Photos</th>
                            <th scope="col" class="px-4 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($incidents as $incident)
                            <tr class="hover:bg-slate-50 {{ $incident->severity === 'critical' && $incident->status !== Incident::STATUS_CLOSED ? 'bg-red-50/60' : '' }}">
                                <td class="whitespace-nowrap px-4 py-3">
                                    <a href="{{ route('fleet.incidents.show', $incident) }}" class="font-mono font-semibold text-fleet-700 hover:underline">{{ $incident->reference_code }}</a>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $incident->severity_badge }}">{{ $incident->severity_label }}</span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-700">{{ $incident->category_label }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-700">{{ $plate($incident->vehicle_id) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $driverLabels[(string) $incident->driver_id] ?? '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <div class="text-slate-800">{{ $incident->occurred_at?->format('d M Y') }}</div>
                                    <div class="text-xs text-slate-500">{{ $incident->occurred_at?->format('H:i') }}</div>
                                </td>
                                <td class="max-w-[14rem] truncate px-4 py-3 text-slate-600" title="{{ $incident->location }}">{{ $incident->location }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($incident->photo_count > 0)
                                        <a href="{{ route('fleet.incidents.show', $incident) }}" class="inline-flex items-center gap-2">
                                            <img src="{{ route('fleet.incidents.photo', [$incident, 0]) }}" alt="" loading="lazy"
                                                 class="h-10 w-10 rounded-md object-cover ring-1 ring-slate-200">
                                            <span class="text-xs text-slate-500">{{ $incident->photo_count }}</span>
                                        </a>
                                    @else
                                        <span class="text-xs text-slate-400">None</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $incident->status_badge }}">{{ $incident->status_label }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-4 py-10 text-center text-sm text-slate-500">No incidents match these filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($incidents->hasPages())
                <div class="border-t border-slate-200 px-5 py-3">{{ $incidents->links() }}</div>
            @endif
        </section>
    </div>
@else
    {{-- =============================================================
         COMPANY DRIVER VIEW (mobile-first, own reports only)
    ============================================================= --}}
    <div class="mx-auto max-w-lg space-y-5">
        <a href="{{ route('fleet.incidents.create') }}"
           class="flex h-14 w-full items-center justify-center gap-2 rounded-xl bg-red-600 text-lg font-semibold text-white shadow-md active:bg-red-700">
            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            Report an incident
        </a>

        <ul class="space-y-3">
            @forelse ($incidents as $incident)
                <li>
                    <a href="{{ route('fleet.incidents.show', $incident) }}"
                       class="flex gap-3 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200 active:bg-slate-50">
                        @if ($incident->photo_count > 0)
                            <img src="{{ route('fleet.incidents.photo', [$incident, 0]) }}" alt="" loading="lazy"
                                 class="h-16 w-16 flex-shrink-0 rounded-lg object-cover">
                        @endif
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono text-sm font-semibold text-slate-800">{{ $incident->reference_code }}</span>
                                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $incident->status_badge }}">{{ $incident->status_label }}</span>
                            </div>
                            <p class="mt-1 text-sm text-slate-700">
                                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $incident->severity_badge }}">{{ $incident->severity_label }}</span>
                                {{ $incident->category_label }} · {{ $plate($incident->vehicle_id) }}
                            </p>
                            <p class="mt-1 truncate text-xs text-slate-500">{{ $incident->occurred_at?->format('d M Y, H:i') }} · {{ $incident->location }}</p>
                        </div>
                    </a>
                </li>
            @empty
                <li class="rounded-xl bg-white p-6 text-center text-sm text-slate-500 shadow-sm ring-1 ring-slate-200">
                    You have not reported any incidents.
                </li>
            @endforelse
        </ul>

        @if ($incidents->hasPages())
            <div>{{ $incidents->links() }}</div>
        @endif
    </div>
@endif
@endsection
