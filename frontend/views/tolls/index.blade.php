{{-- Feature 8 — Toll & parking expenses. Managers: desktop ledger with trip cost cards. Drivers: own expenses, mobile list. --}}
@extends('layouts.app')

@section('title', $isManager ? 'Toll & Parking' : 'My Toll Claims')
@section('page-title', $isManager ? 'Toll & Parking Expenses' : 'My Toll & Parking Claims')

@push('head')
    <style>[x-cloak] { display: none !important; }</style>
@endpush

@section('content')
@php
    $bdt   = fn ($value) => 'BDT '.number_format((float) $value, 2);
    $plate = fn ($vehicleId) => $vehicles->get((string) $vehicleId)?->plate_number ?? 'Unknown vehicle';
    $route = function ($trip) {
        if ($trip === null) {
            return 'Trip not found';
        }

        return ($trip->route_details['origin'] ?? 'Start').' → '.($trip->route_details['destination'] ?? 'Destination');
    };
    $typeBadge = fn ($type) => $type === 'parking'
        ? 'bg-sky-100 text-sky-800'
        : 'bg-amber-100 text-amber-800';
@endphp

<div x-data="{
        open: false, url: '', pdf: false, title: '',
        show(url, pdf, title) { this.url = url; this.pdf = pdf; this.title = title; this.open = true; },
        close() { this.open = false; this.url = ''; },
     }"
     @keydown.escape.window="close()">

@if ($isManager)
    {{-- =============================================================
         FLEET MANAGER VIEW (desktop-first)
    ============================================================= --}}
    <div class="space-y-6">

        {{-- Filters --}}
        <div class="flex flex-wrap items-end gap-4 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
            <form method="GET" action="{{ route('fleet.toll-expenses.index') }}" class="flex flex-1 flex-wrap items-end gap-4">
                @if (! empty($filters['type']))
                    <input type="hidden" name="type" value="{{ $filters['type'] }}">
                @endif
                <div class="min-w-[16rem] flex-1">
                    <label for="filter-trip" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Trip</label>
                    <select id="filter-trip" name="trip_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-fleet-500">
                        <option value="">All trips</option>
                        @foreach ($tripOptions as $id => $label)
                            <option value="{{ $id }}" @selected(($filters['trip_id'] ?? null) === $id)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-[12rem]">
                    <label for="filter-vehicle" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Vehicle</label>
                    <select id="filter-vehicle" name="vehicle_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-fleet-500">
                        <option value="">All vehicles</option>
                        @foreach ($vehicles as $id => $vehicle)
                            <option value="{{ $id }}" @selected(($filters['vehicle_id'] ?? null) === $id)>{{ $vehicle->plate_number }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="rounded-lg bg-fleet-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-fleet-700">Apply</button>
                    <a href="{{ route('fleet.toll-expenses.index') }}" class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-600 ring-1 ring-slate-300 hover:bg-slate-50">Reset</a>
                </div>
            </form>

            {{-- Expense type toggle --}}
            <div class="inline-flex rounded-lg bg-slate-100 p-1 text-sm font-semibold" role="group" aria-label="Expense type">
                @foreach (['' => 'All', 'toll' => 'Tolls', 'parking' => 'Parking'] as $value => $label)
                    @php $active = ($filters['type'] ?? '') === $value; @endphp
                    <a href="{{ request()->fullUrlWithQuery(['type' => $value ?: null, 'page' => null]) }}"
                       class="rounded-md px-3 py-1.5 transition {{ $active ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800' }}"
                       @if ($active) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </div>

            <a href="{{ route('fleet.toll-expenses.create', array_filter(['trip_id' => $filters['trip_id'] ?? null])) }}"
               class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Add expense
            </a>
        </div>

        {{-- Totals for the current filter --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <x-stat-card label="Toll spend" :value="$bdt($totals['toll'])" color="amber" subtext="Matching the filters" />
            <x-stat-card label="Parking spend" :value="$bdt($totals['parking'])" color="blue" subtext="Matching the filters" />
            <x-stat-card label="Expenses" :value="number_format($totals['count'])" color="slate"
                         :subtext="$bdt($totals['toll'] + $totals['parking']).' in total'" />
        </div>

        {{-- Trip cost breakdown cards --}}
        @if ($breakdowns !== [])
            <section aria-labelledby="breakdown-title">
                <h2 id="breakdown-title" class="mb-3 text-sm font-semibold text-slate-800">
                    {{ ! empty($filters['trip_id']) ? 'Trip operating cost' : 'Trip operating costs on this page' }}
                </h2>
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($breakdowns as $tripId => $row)
                        @php
                            $trip  = $row['trip'];
                            $total = $row['total_trip_cost'];
                            $parts = [
                                ['Fuel', $row['fuel_cost'], 'bg-emerald-500'],
                                ['Tolls', $row['toll_cost'], 'bg-amber-500'],
                                ['Parking', $row['parking_cost'], 'bg-sky-500'],
                            ];
                        @endphp
                        <article class="flex flex-col rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                            <div class="flex items-center justify-between gap-2">
                                <x-status-badge :value="$trip->status" />
                                @php $tripDate = $trip->actual_start_time ?? $trip->scheduled_time; @endphp
                                <span class="text-xs text-slate-500">{{ $tripDate?->format('d M Y') }}</span>
                            </div>
                            <h3 class="mt-2 font-semibold text-slate-800">{{ $route($trip) }}</h3>
                            <p class="text-sm text-slate-500">{{ $plate($trip->vehicle_id) }} · {{ $driverLabels[(string) $trip->driver_id] ?? 'Unknown driver' }}</p>

                            {{-- Proportion bar --}}
                            <div class="mt-4 flex h-2 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                                @foreach ($parts as [$label, $value, $color])
                                    @if ($total > 0 && $value > 0)
                                        <div class="{{ $color }}" style="width: {{ round($value / $total * 100, 1) }}%"></div>
                                    @endif
                                @endforeach
                            </div>

                            <dl class="mt-3 space-y-1.5 text-sm">
                                @foreach ($parts as [$label, $value, $color])
                                    <div class="flex items-center justify-between">
                                        <dt class="flex items-center gap-2 text-slate-600"><span class="h-2.5 w-2.5 rounded-sm {{ $color }}"></span>{{ $label }}</dt>
                                        <dd class="tabular-nums text-slate-800">{{ $bdt($value) }}</dd>
                                    </div>
                                @endforeach
                                <div class="flex items-center justify-between border-t border-slate-200 pt-2 font-semibold">
                                    <dt class="text-slate-800">Operating cost</dt>
                                    <dd class="tabular-nums text-slate-900">{{ $bdt($total) }}</dd>
                                </div>
                                @if ($row['misc_cost'] > 0)
                                    <p class="text-xs text-slate-500">Plus {{ $bdt($row['misc_cost']) }} miscellaneous entered on the trip.</p>
                                @endif
                                @unless ($row['recalculated'])
                                    <p class="text-xs text-amber-700">Figures were entered on the trip and not yet rolled up from the ledgers.</p>
                                @endunless
                            </dl>

                            @if (($filters['trip_id'] ?? null) !== $tripId)
                                <a href="{{ route('fleet.toll-expenses.index', ['trip_id' => $tripId]) }}"
                                   class="mt-4 text-sm font-semibold text-fleet-700 hover:underline">Show this trip's expenses →</a>
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Ledger --}}
        <section class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-slate-200">
            <div class="border-b border-slate-200 px-5 py-3">
                <h2 class="text-sm font-semibold text-slate-800">
                    Expenses <span class="font-normal text-slate-500">· {{ number_format($expenses->total()) }} {{ \Illuminate\Support\Str::plural('record', $expenses->total()) }}</span>
                </h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th scope="col" class="px-4 py-3">Paid</th>
                            <th scope="col" class="px-4 py-3">Type</th>
                            <th scope="col" class="px-4 py-3">Location</th>
                            <th scope="col" class="px-4 py-3">Trip</th>
                            <th scope="col" class="px-4 py-3">Vehicle</th>
                            <th scope="col" class="px-4 py-3">Driver</th>
                            <th scope="col" class="px-4 py-3 text-right">Amount</th>
                            <th scope="col" class="px-4 py-3">Receipt</th>
                            <th scope="col" class="px-4 py-3"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($expenses as $expense)
                            <tr class="hover:bg-slate-50">
                                <td class="whitespace-nowrap px-4 py-3">
                                    <div class="font-medium text-slate-800">{{ $expense->logged_at?->format('d M Y') }}</div>
                                    <div class="text-xs text-slate-500">{{ $expense->logged_at?->format('H:i') }}</div>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $typeBadge($expense->type) }}">{{ $expense->type_label }}</span>
                                </td>
                                <td class="px-4 py-3 text-slate-800">{{ $expense->location_name }}</td>
                                <td class="px-4 py-3">
                                    <a href="{{ route('fleet.toll-expenses.index', ['trip_id' => $expense->trip_id]) }}"
                                       class="text-fleet-700 hover:underline">{{ $route($trips->get((string) $expense->trip_id)) }}</a>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $plate($expense->vehicle_id) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $driverLabels[(string) $expense->driver_id] ?? '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums text-slate-900">{{ $bdt($expense->amount) }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($expense->receipt_path)
                                        <button type="button"
                                                @click="show(@js(route('fleet.toll-expenses.receipt', $expense)), @js($expense->receipt_is_pdf), @js($expense->type_label.' · '.$expense->location_name))"
                                                class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-semibold text-fleet-700 ring-1 ring-fleet-200 hover:bg-fleet-50">
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                            View
                                        </button>
                                    @else
                                        <span class="text-xs text-slate-400">None</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <form method="POST" action="{{ route('fleet.toll-expenses.destroy', $expense) }}"
                                          onsubmit="return confirm('Delete this expense? The trip cost will be recalculated.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-xs font-semibold text-red-600 hover:text-red-800">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-4 py-10 text-center text-sm text-slate-500">No expenses match these filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($expenses->hasPages())
                <div class="border-t border-slate-200 px-5 py-3">{{ $expenses->links() }}</div>
            @endif
        </section>
    </div>
@else
    {{-- =============================================================
         COMPANY DRIVER VIEW (mobile-first, own expenses only)
    ============================================================= --}}
    <div class="mx-auto max-w-lg space-y-5">
        <a href="{{ route('fleet.toll-expenses.create') }}"
           class="flex h-14 w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 text-lg font-semibold text-white shadow-md active:bg-emerald-700">
            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            Add toll or parking
        </a>

        <div class="grid grid-cols-2 gap-3 text-center">
            <div class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-slate-200">
                <p class="text-lg font-bold tabular-nums text-slate-800">{{ number_format($totals['toll'], 0) }}</p>
                <p class="text-xs text-slate-500">BDT on tolls</p>
            </div>
            <div class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-slate-200">
                <p class="text-lg font-bold tabular-nums text-slate-800">{{ number_format($totals['parking'], 0) }}</p>
                <p class="text-xs text-slate-500">BDT on parking</p>
            </div>
        </div>

        <ul class="space-y-3">
            @forelse ($expenses as $expense)
                <li class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $typeBadge($expense->type) }}">{{ $expense->type_label }}</span>
                            <p class="mt-1.5 font-semibold text-slate-800">{{ $expense->location_name }}</p>
                            <p class="truncate text-sm text-slate-500">{{ $route($trips->get((string) $expense->trip_id)) }}</p>
                        </div>
                        <p class="whitespace-nowrap text-lg font-bold tabular-nums text-slate-900">{{ number_format($expense->amount, 2) }}</p>
                    </div>
                    <div class="mt-3 flex items-center justify-between text-sm">
                        <span class="text-slate-500">{{ $plate($expense->vehicle_id) }} · {{ $expense->logged_at?->format('d M, H:i') }}</span>
                        @if ($expense->receipt_path)
                            <button type="button"
                                    @click="show(@js(route('fleet.toll-expenses.receipt', $expense)), @js($expense->receipt_is_pdf), @js($expense->location_name))"
                                    class="min-h-[44px] px-2 font-semibold text-fleet-700">Receipt</button>
                        @else
                            <span class="text-xs text-slate-400">No receipt</span>
                        @endif
                    </div>
                </li>
            @empty
                <li class="rounded-xl bg-white p-6 text-center text-sm text-slate-500 shadow-sm ring-1 ring-slate-200">
                    You have not added any toll or parking expenses yet.
                </li>
            @endforelse
        </ul>

        @if ($expenses->hasPages())
            <div>{{ $expenses->links() }}</div>
        @endif
    </div>
@endif

    {{-- Receipt preview modal --}}
    <div x-show="open" x-cloak x-transition.opacity
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/70 p-4"
         @click.self="close()" role="dialog" aria-modal="true" :aria-label="'Receipt: ' + title">
        <div class="flex max-h-full w-full max-w-3xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
                <h2 class="truncate text-sm font-semibold text-slate-800" x-text="title"></h2>
                <div class="flex items-center gap-2">
                    <a :href="url" target="_blank" rel="noopener" class="rounded-md px-3 py-1.5 text-sm font-semibold text-fleet-700 hover:bg-fleet-50">Open</a>
                    <button type="button" @click="close()" class="rounded-md p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800" aria-label="Close">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </div>
            <div class="min-h-[16rem] flex-1 overflow-auto bg-slate-100">
                <template x-if="open && pdf">
                    <iframe :src="url" class="h-[75vh] w-full" title="Receipt PDF"></iframe>
                </template>
                <template x-if="open && !pdf">
                    <img :src="url" alt="Receipt photo" class="mx-auto max-h-[75vh] object-contain">
                </template>
            </div>
        </div>
    </div>
</div>
@endsection
