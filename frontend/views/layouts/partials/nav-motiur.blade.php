{{--
    FleetCare — Motiur Rahman Mim (Member 4) sidebar section
    Features 7, 8, 13, 16, 17. Include once inside the layout's <nav>:

        @includeIf('layouts.partials.nav-motiur')

    Role groups come from config('motiur.roles'). Hiding a link here is only
    a convenience: each controller must still authorize the request.
--}}
@php
    $role      = auth()->user()?->role;
    $isManager = in_array($role, config('motiur.roles.fleet_manager', []), true);
    $isDriver  = in_array($role, config('motiur.roles.company_driver', []), true);
@endphp

@if ($isManager || $isDriver)
    <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-widest text-fleet-400">
        {{ $isManager ? 'Fleet Intelligence' : 'My Driving' }}
    </p>

    {{-- Feature 7 — Fuel logs: drivers record refuels, managers review anomalies --}}
    <x-nav-link href="{{ route('fleet.fuel-logs.index') }}" :active="request()->routeIs('fleet.fuel-logs.*')">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z"/>
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M9.879 16.121A3 3 0 1012.015 11L11 14H9c0 .768.293 1.536.879 2.121z"/>
        </svg>
        {{ $isManager ? 'Fuel Anomalies' : 'My Fuel Logs' }}
    </x-nav-link>

    {{-- Feature 8 — Toll expenses: drivers submit claims, managers approve --}}
    <x-nav-link href="{{ route('fleet.toll-expenses.index') }}" :active="request()->routeIs('fleet.toll-expenses.*')">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
        </svg>
        {{ $isManager ? 'Toll Expenses' : 'My Toll Claims' }}
    </x-nav-link>

    {{-- Feature 13 — Incidents: drivers report, managers investigate --}}
    <x-nav-link href="{{ route('fleet.incidents.index') }}" :active="request()->routeIs('fleet.incidents.*')">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
        </svg>
        {{ $isManager ? 'Incident Reports' : 'Report Incident' }}
    </x-nav-link>

    {{-- Feature 16 — Scorecards: managers see all drivers, drivers see their own --}}
    <x-nav-link href="{{ route('fleet.driver-scores.index') }}" :active="request()->routeIs('fleet.driver-scores.*')">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/>
        </svg>
        {{ $isManager ? 'Driver Scorecards' : 'My Scorecard' }}
    </x-nav-link>

    {{-- Feature 17 — Fleet analytics (managers only) --}}
    @if ($isManager)
        <x-nav-link href="{{ route('fleet.analytics.index') }}" :active="request()->routeIs('fleet.analytics.*')">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
            </svg>
            Fleet Analytics
        </x-nav-link>
    @endif
@endif
