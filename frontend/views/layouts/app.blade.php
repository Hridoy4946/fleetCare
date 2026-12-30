<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-100">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='%231e3a8a'%3E%3Crect width='24' height='24' rx='5'/%3E%3Cpath fill='none' stroke='white' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round' d='M8 16a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zm10 0a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zM12 15V7H5v8h1m6 0h3m2 0l1-1v-3l-2-3h-3v7'/%3E%3C/svg%3E" />
    <title>@yield('title', 'FleetCare') — FleetCare Portal</title>

    {{-- Dark mode bootstrap (runs before paint to avoid flash) --}}
    <script>
        if (localStorage.getItem('fc_theme') === 'dark') {
            document.documentElement.classList.add('dark');
        }
    </script>

    {{-- Tailwind CSS CDN --}}
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        fleet: {
                            50:  '#eff6ff',
                            100: '#dbeafe',
                            500: '#3b82f6',
                            600: '#2563eb',
                            700: '#1d4ed8',
                            800: '#1e40af',
                            900: '#1e3a8a',
                        }
                    },
                    fontFamily: {
                        sans: ['Inter', 'ui-sans-serif', 'system-ui'],
                    }
                }
            }
        }
    </script>

    {{-- Google Font: Inter --}}
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

    <style>
        html.dark, html.dark body { background-color: #0f172a; color: #e2e8f0; }
        html.dark header { background-color: #1e293b !important; border-color: #334155 !important; }
        html.dark .bg-white { background-color: #1e293b !important; }
        html.dark .bg-slate-50 { background-color: #0f172a !important; }
        html.dark .bg-slate-100 { background-color: #0f172a !important; }
        html.dark .text-slate-900, html.dark .text-slate-800 { color: #f1f5f9 !important; }
        html.dark .text-slate-700, html.dark .text-slate-600 { color: #cbd5e1 !important; }
        html.dark .text-slate-500 { color: #94a3b8 !important; }
        html.dark .border-slate-100, html.dark .border-slate-200, html.dark .border-slate-300 { border-color: #334155 !important; }
        html.dark .ring-slate-200 { --tw-ring-color: #334155 !important; }
        html.dark .divide-slate-100 > :not([hidden]) ~ :not([hidden]),
        html.dark .divide-slate-200 > :not([hidden]) ~ :not([hidden]) { border-color: #334155 !important; }
        html.dark input, html.dark select, html.dark textarea {
            background-color: #0f172a !important;
            border-color: #475569 !important;
            color: #f1f5f9 !important;
        }
        html.dark input::placeholder, html.dark textarea::placeholder { color: #64748b !important; }
        html.dark tr:hover { background-color: rgba(51, 65, 85, 0.45) !important; }
        /* Text links on dark cards; links on light tinted badges keep their dark text. */
        html.dark a:is(.text-fleet-600, .text-fleet-700, .text-blue-600, .text-blue-700):not(.bg-fleet-50, .bg-fleet-100, .bg-blue-50, .bg-blue-100) { color: #93c5fd !important; }
        html.dark a.hover\:bg-fleet-50:hover { background-color: #334155 !important; }
        /* Highlighted rows: a dark tint, so the light row text stays readable. */
        html.dark tr.bg-amber-50, html.dark tr.bg-amber-50\/40 { background-color: rgba(180, 83, 9, 0.22) !important; }
        html.dark tr.bg-red-50, html.dark tr.bg-red-50\/50 { background-color: rgba(185, 28, 28, 0.22) !important; }
        html.dark tr[class*="bg-amber-50"] .text-amber-700 { color: #fbbf24 !important; }

        /* Phones: the menu stays off screen until the menu button opens it. */
        @media (max-width: 767px) {
            #sidebar { position: fixed; top: 0; bottom: 0; left: 0; z-index: 60; transform: translateX(-100%); }
            #sidebar.open { transform: none; }
        }
    </style>

    @stack('head')
</head>

<body class="h-full font-sans antialiased">

<div class="flex h-screen overflow-hidden">

    {{-- ================================================================
         SIDEBAR
    ================================================================ --}}
    <aside id="sidebar"
           class="flex flex-col w-64 bg-fleet-900 text-white shadow-xl flex-shrink-0
                  transition-transform duration-300 ease-in-out">

        {{-- Brand --}}
        <div class="flex items-center gap-3 px-6 py-5 border-b border-fleet-800">
            <div class="flex items-center justify-center w-9 h-9 rounded-lg bg-fleet-500 shadow">
                {{-- Truck icon (inline SVG) --}}
                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10l1.5 1M13 16H3m10 0h4m2 0l1.5-1V11l-2-4H13v9m0 0h1"/>
                </svg>
            </div>
            <div>
                <span class="text-lg font-bold tracking-tight">FleetCare</span>
                <p class="text-xs text-fleet-300 leading-none mt-0.5">Fleet Management Portal</p>
            </div>
        </div>

        {{-- Navigation --}}
        @php
            $navRole = auth()->user()?->role;
            $isClient = in_array($navRole, ['internal_client', 'client'], true);
            $isDriver = $navRole === 'driver';
            $isFinance = $navRole === 'finance';
            $canWriteFleetOps = in_array($navRole, ['super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin'], true);
        @endphp
        <nav class="flex-1 overflow-y-auto py-4 px-3 space-y-1">

            {{-- Drivers, clients, and finance do not see the fleet-wide overview / registry links. --}}
            @if(!$isClient && !$isDriver && !$isFinance)
            {{-- Dashboard --}}
            <x-nav-link href="{{ route('dashboard') }}" :active="request()->routeIs('dashboard')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                </svg>
                Dashboard
            </x-nav-link>

            {{-- Section: Fleet --}}
            <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-widest text-fleet-400">Fleet</p>

            <x-nav-link href="{{ route('vehicles.index') }}" :active="request()->routeIs('vehicles.*')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M8 16H4a2 2 0 01-2-2V6a2 2 0 012-2h12a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-5a2 2 0 00-2-2H10a2 2 0 00-2 2v5a2 2 0 002 2z"/>
                </svg>
                Vehicles
            </x-nav-link>

            <x-nav-link href="{{ route('drivers.index') }}" :active="request()->routeIs('drivers.*')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                Drivers
            </x-nav-link>

            @endif

            {{-- Feature 6: clients see their own requests; Fleet Managers review all requests. --}}
            @if(in_array(auth()->user()?->role, ['internal_client', 'client', 'fleet_manager', 'super_admin']))
            <x-nav-link href="{{ route('bookings.index') }}" :active="request()->routeIs('bookings.*')">
                {{ auth()->user()->managesFleet() ? 'Client Booking Queue' : 'My Transport Bookings' }}
            </x-nav-link>
            @endif

            @if(!$isClient && !$isFinance && $navRole !== 'maintenance_staff')
            {{-- Section: Operations --}}
            <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-widest text-fleet-400">Operations</p>

            @if(auth()->user()?->managesFleet())
            <x-nav-link href="{{ route('trips.index') }}" :active="request()->routeIs('trips.*')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                </svg>
                Dispatch Dashboard
            </x-nav-link>
            @else
            <x-nav-link href="{{ route('trips.index') }}" :active="request()->routeIs('trips.index')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                </svg>
                Trip History
            </x-nav-link>
            @endif

            @if(auth()->user()?->managesFleet() || auth()->user()?->role === 'driver')
            <x-nav-link href="{{ route('driver-shifts.index') }}" :active="request()->routeIs('driver-shifts.*')">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0Z"/>
                </svg>
                Driver Shifts
            </x-nav-link>
            @endif

            <x-nav-link href="{{ route('fuel-logs.index') }}" :active="request()->routeIs('fuel-logs.*', 'fleet.fuel-logs.*')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M13 10V3L4 14h7v7l9-11h-7z"/>
                </svg>
                Fuel Logs
            </x-nav-link>

            {{-- Feature 8 (Motiur): toll & parking expenses allocated to trips --}}
            <x-nav-link href="{{ route('fleet.toll-expenses.index') }}" :active="request()->routeIs('fleet.toll-expenses.*')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                </svg>
                Toll &amp; Parking
            </x-nav-link>

            {{-- Features 13 and 16 (Motiur): managers see everyone, drivers their own records --}}
            @if(in_array(auth()->user()?->role, array_merge(config('motiur.roles.fleet_manager', []), config('motiur.roles.company_driver', [])), true))
            <x-nav-link href="{{ route('fleet.incidents.index') }}" :active="request()->routeIs('fleet.incidents.*')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                Incidents
            </x-nav-link>

            <x-nav-link href="{{ route('fleet.driver-scores.index') }}" :active="request()->routeIs('fleet.driver-scores.*')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/>
                </svg>
                {{ auth()->user()?->role === 'driver' ? 'My Scorecard' : 'Driver Scorecards' }}
            </x-nav-link>
            @endif

            @endif {{-- end operations section (hidden from client, finance, maintenance_staff) --}}

            @if(in_array($navRole, ['super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin'], true))
            {{-- Section: Maintenance --}}
            <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-widest text-fleet-400">Maintenance</p>

            <x-nav-link href="{{ route('maintenance.index') }}" :active="request()->routeIs('maintenance.*')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                Work Orders
            </x-nav-link>

            <x-nav-link href="{{ route('vendors.index') }}" :active="request()->routeIs('vendors.*')">Vendor Directory</x-nav-link>
            <x-nav-link href="{{ route('inventory.index') }}" :active="request()->routeIs('inventory.index')">Spare Parts &amp; Stock</x-nav-link>
            <x-nav-link href="{{ route('maintenance-alerts.index') }}" :active="request()->routeIs('maintenance-alerts.*')">Maintenance Alerts</x-nav-link>
            <x-nav-link href="{{ route('tires.index') }}" :active="request()->routeIs('tires.*')">Tires &amp; Tread</x-nav-link>
            <x-nav-link href="{{ route('inventory.reorder') }}" :active="request()->routeIs('inventory.reorder')">Reorder Alerts</x-nav-link>
            <x-nav-link href="{{ route('inventory.ledger') }}" :active="request()->routeIs('inventory.ledger')">Warehouse Ledger</x-nav-link>

            @endif

            {{-- Section: Analytics (staff only; drivers & clients get 403) --}}
            @if(!$isClient && !$isDriver)
            <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-widest text-fleet-400">Analytics</p>

            @if(!$isFinance)
            <x-nav-link href="{{ route('analytics.index') }}" :active="request()->routeIs('analytics.index')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>
                Dashboard
            </x-nav-link>
            @endif

            <x-nav-link href="{{ route('analytics.cost-per-km') }}" :active="request()->routeIs('analytics.cost-per-km')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                Cost per KM
            </x-nav-link>

            {{-- Feature 17 (Motiur): fleet cost & CPK dashboard, managers only --}}
            @if(in_array($navRole, config('motiur.roles.fleet_manager', []), true))
            <x-nav-link href="{{ route('fleet.analytics.index') }}" :active="request()->routeIs('fleet.analytics.*')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                </svg>
                Fleet Cost &amp; CPK
            </x-nav-link>
            @endif

            @if(!$isFinance)
            <x-nav-link href="{{ route('analytics.fuel-efficiency') }}" :active="request()->routeIs('analytics.fuel-efficiency')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                </svg>
                Fuel Efficiency
            </x-nav-link>

            <x-nav-link href="{{ route('analytics.department-costs') }}" :active="request()->routeIs('analytics.department-costs')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                </svg>
                Department Costs
            </x-nav-link>

            <x-nav-link href="{{ route('analytics.expiry-alerts') }}" :active="request()->routeIs('analytics.expiry-alerts')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                </svg>
                Expiry Alerts
            </x-nav-link>
            @endif

            {{-- Feature 15: Insurance Policies (read-only for super_admin/finance) --}}
            <x-nav-link href="{{ route('insurance.index') }}" :active="request()->routeIs('insurance.*')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                </svg>
                Insurance Policies
            </x-nav-link>
            @endif

            {{-- Section: Administration --}}
            @if($navRole === 'super_admin' || $navRole === 'fleet_manager')
            <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-widest text-fleet-400">Administration</p>

            <x-nav-link href="{{ route('audit-logs.index') }}" :active="request()->routeIs('audit-logs.*')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                Audit Logs
            </x-nav-link>

            @if($navRole === 'super_admin')
            <x-nav-link href="{{ route('signup-requests.index') }}" :active="request()->routeIs('signup-requests.*')">
                Sign-up Requests
                @php $pendingSignups = \App\Models\SignupRequest::where('status', 'Pending')->count(); @endphp
                @if($pendingSignups)
                <span class="ml-auto px-2 py-0.5 rounded-full bg-red-500 text-white text-[10px] font-bold">{{ $pendingSignups }}</span>
                @endif
            </x-nav-link>
            @endif

            {{-- Feature 19: Bulk Import (write roles only; super_admin is read-only in FleetOperations) --}}
            @if($canWriteFleetOps)
            <x-nav-link href="{{ route('imports.index') }}" :active="request()->routeIs('imports.*')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                </svg>
                Bulk Import
            </x-nav-link>
            @endif
            @endif
        </nav>

        {{-- User Profile Footer --}}
        <div class="border-t border-fleet-800 px-4 py-3">
            @auth
            <div class="flex items-center gap-3">
                <a href="{{ route('profile.show') }}"
                   title="View Account Details"
                   class="flex items-center gap-3 flex-1 min-w-0 rounded-lg p-1 -m-1 hover:bg-fleet-800 transition-colors">
                    <div class="flex-shrink-0 w-9 h-9 rounded-full bg-fleet-600 flex items-center justify-center text-sm font-bold uppercase text-white">
                        {{ substr(auth()->user()->name, 0, 1) }}
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-white truncate">{{ auth()->user()->name }}</p>
                        <p class="text-xs text-fleet-300 truncate capitalize">{{ str_replace('_', ' ', auth()->user()->role) }}</p>
                    </div>
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" title="Logout"
                            class="text-fleet-400 hover:text-white transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                        </svg>
                    </button>
                </form>
            </div>
            @endauth
        </div>
    </aside>
    <script>
        // Tapping anywhere else closes the phone menu.
        document.addEventListener('click', (e) => {
            if (!e.target.closest('#sidebar, #menu-button')) document.getElementById('sidebar').classList.remove('open');
        });
    </script>

    {{-- ================================================================
         MAIN CONTENT AREA
    ================================================================ --}}
    <div class="flex flex-col flex-1 overflow-hidden">

        {{-- ---- TOP NAVIGATION BAR ---- --}}
        <header class="bg-white border-b border-slate-200 shadow-sm z-10">
            <div class="flex items-center justify-between px-4 md:px-6 py-3">
                <button type="button" id="menu-button" aria-label="Open menu" aria-controls="sidebar"
                        onclick="document.getElementById('sidebar').classList.toggle('open')"
                        class="md:hidden -ml-2 mr-2 p-2 text-slate-600 hover:bg-slate-100 rounded-lg">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>

                {{-- Page title / breadcrumbs --}}
                <div class="flex-1 min-w-0">
                    <h1 class="text-xl font-semibold text-slate-800">@yield('page-title', 'Dashboard')</h1>
                    @hasSection('breadcrumbs')
                    <nav class="flex mt-0.5" aria-label="Breadcrumb">
                        <ol class="flex items-center space-x-1 text-xs text-slate-500">
                            @yield('breadcrumbs')
                        </ol>
                    </nav>
                    @endif
                </div>

                {{-- Right-side actions --}}
                <div class="flex items-center gap-3">
                    {{-- Quick search: opens pages from this role's own menu --}}
                    <div class="relative hidden md:block" x-data="quickSearch()" @click.outside="open = false" @keydown.escape="open = false">
                        <input id="global-quick-search" name="q" type="text" placeholder="Quick search…" autocomplete="off"
                               x-model="q" @input="open = true" @focus="open = true" @keydown.enter.prevent="go()"
                               class="w-56 pl-9 pr-4 py-1.5 text-sm rounded-lg border border-slate-200
                                      bg-slate-50 text-slate-700 placeholder-slate-400
                                      focus:outline-none focus:ring-2 focus:ring-fleet-500 focus:border-transparent
                                      transition" />
                        <svg class="absolute left-2.5 top-2 w-4 h-4 text-slate-400" fill="none"
                             stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <template x-if="open && q.trim()">
                            <div class="absolute right-0 top-full mt-1 w-72 max-h-80 overflow-y-auto bg-white rounded-lg shadow-lg ring-1 ring-slate-200 py-1 z-50">
                                <template x-for="result in results()" :key="result.href + result.label">
                                    <a :href="result.href" x-text="result.label" class="block px-4 py-2 text-sm text-slate-700 hover:bg-slate-50"></a>
                                </template>
                                <p x-show="!results().length" class="px-4 py-2 text-sm text-slate-500">No match.</p>
                            </div>
                        </template>
                    </div>

                    {{-- Dark / Light mode toggle --}}
                    <button type="button"
                            x-data="{ dark: document.documentElement.classList.contains('dark') }"
                            @click="dark = !dark; document.documentElement.classList.toggle('dark', dark); localStorage.setItem('fc_theme', dark ? 'dark' : 'light');"
                            :title="dark ? 'Switch to light mode' : 'Switch to dark mode'"
                            aria-label="Toggle dark mode"
                            class="p-2 text-slate-500 hover:text-slate-800 hover:bg-slate-100 rounded-lg transition">
                        <svg x-show="!dark" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/>
                        </svg>
                        <svg x-show="dark" style="display:none" class="w-5 h-5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/>
                        </svg>
                    </button>

                    {{-- Live Notification Bell Dropdown --}}
                    @php
                        $bellState = auth()->check()
                            ? app(\App\Services\NotificationBellService::class)->stateForUser(auth()->user())
                            : ['items' => [], 'count' => 0, 'has_dismissed' => false];
                    @endphp
                    <div class="relative"
                         x-data="{
                             open: false,
                             busy: false,
                             items: @js($bellState['items']),
                             hasDismissed: @js($bellState['has_dismissed']),
                             async postAction(url) {
                                 if (this.busy) return;
                                 this.busy = true;
                                 try {
                                     const token = document.querySelector('meta[name=csrf-token]')?.content || '';
                                     const res = await fetch(url, {
                                         method: 'POST',
                                         headers: {
                                             'Accept': 'application/json',
                                             'X-CSRF-TOKEN': token,
                                         },
                                     });
                                     if (res.ok) {
                                         const data = await res.json();
                                         if (data.state) {
                                             this.items = data.state.items;
                                             this.hasDismissed = data.state.has_dismissed;
                                         }
                                     }
                                 } finally {
                                     this.busy = false;
                                 }
                             }
                         }"
                         @click.outside="open = false">
                        <button type="button"
                                @click="open = !open"
                                aria-label="Notifications"
                                class="relative p-2 text-slate-500 hover:text-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 rounded-lg transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                      d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                            </svg>
                            <span x-show="items.length > 0"
                                  x-text="items.length > 9 ? '9+' : items.length"
                                  @if($bellState['count'] === 0) style="display:none" @endif
                                  class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 flex items-center justify-center rounded-full bg-red-500 text-white text-[10px] font-bold ring-2 ring-white dark:ring-slate-800">
                                {{ $bellState['count'] > 9 ? '9+' : $bellState['count'] }}
                            </span>
                        </button>

                        <div x-show="open" x-transition style="display:none"
                             class="absolute right-0 mt-2 w-80 bg-white rounded-xl shadow-lg ring-1 ring-slate-200 z-50 overflow-hidden">
                            <div class="flex items-center justify-between px-4 py-3 border-b border-slate-100">
                                <span class="text-sm font-semibold text-slate-800">Notifications</span>
                                <div class="flex items-center gap-3">
                                    <span class="text-xs text-slate-500" x-text="items.length + ' active'">{{ $bellState['count'] }} active</span>
                                    <button type="button"
                                            x-show="items.length > 0"
                                            :disabled="busy"
                                            @click="postAction('{{ route('notifications.clear') }}')"
                                            class="text-xs font-medium text-fleet-600 hover:text-fleet-700 dark:text-blue-400 dark:hover:text-blue-300 disabled:opacity-50 transition">
                                        Clear
                                    </button>
                                </div>
                            </div>
                            <div class="max-h-80 overflow-y-auto divide-y divide-slate-100">
                                <template x-for="item in items" :key="item.key">
                                    <a :href="item.url"
                                       class="flex items-start gap-3 px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-700/50 transition">
                                        <span class="mt-1.5 flex-shrink-0 w-2 h-2 rounded-full"
                                              :class="item.level === 'danger' ? 'bg-red-500' : (item.level === 'warning' ? 'bg-amber-500' : 'bg-blue-500')"></span>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-sm font-medium text-slate-800" x-text="item.title"></p>
                                            <p class="text-xs text-slate-500 mt-0.5" x-text="item.subtitle"></p>
                                        </div>
                                    </a>
                                </template>
                                <div x-show="items.length === 0" class="px-4 py-8 text-center text-sm text-slate-400 space-y-2">
                                    <p>All caught up — no active alerts.</p>
                                    <button type="button"
                                            x-show="hasDismissed"
                                            :disabled="busy"
                                            @click="postAction('{{ route('notifications.restore') }}')"
                                            class="inline-flex items-center text-xs font-medium text-fleet-600 hover:underline dark:text-blue-400 disabled:opacity-50">
                                        Restore alerts
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        {{-- ---- FLASH MESSAGE BANNERS ---- --}}
        <div class="px-6 pt-4 space-y-2">

            @if(session('success'))
            <div x-data="{ show: true }" x-show="show" x-transition
                 class="flex items-center gap-3 px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm shadow-sm">
                <svg class="w-5 h-5 flex-shrink-0 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span class="flex-1">{{ session('success') }}</span>
                <button @click="show = false" class="text-emerald-500 hover:text-emerald-700">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            @endif

            @if(session('error'))
            <div x-data="{ show: true }" x-show="show" x-transition
                 class="flex items-center gap-3 px-4 py-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm shadow-sm">
                <svg class="w-5 h-5 flex-shrink-0 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span class="flex-1">{{ session('error') }}</span>
                <button @click="show = false" class="text-red-500 hover:text-red-700">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            @endif

            @if(session('warning'))
            <div class="flex items-center gap-3 px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-sm shadow-sm">
                <svg class="w-5 h-5 flex-shrink-0 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                <span>{{ session('warning') }}</span>
            </div>
            @endif

            @if($errors->any())
            <div class="px-4 py-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm shadow-sm">
                <p class="font-semibold mb-1">{{ $errors->has('dispatch') ? 'Dispatch not permitted:' : 'Please fix the following errors:' }}</p>
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
            @endif

        </div>

        {{-- ---- PAGE CONTENT ---- --}}
        <main class="flex-1 overflow-y-auto px-6 py-4 pb-16">
            @yield('content')
        </main>

    </div>{{-- /main content area --}}
</div>{{-- /flex wrapper --}}

<script>
// Quick search offers only what the sidebar already shows, so it can never expose another role's pages.
function quickSearch() {
    return {
        q: '',
        open: false,
        results() {
            const term = this.q.trim();
            if (!term) return [];
            const pages = [...document.querySelectorAll('#sidebar nav a[href]')]
                .map((a) => ({ label: a.textContent.trim().replace(/\s+/g, ' '), href: a.href }));
            const matches = pages.filter((p) => p.label.toLowerCase().includes(term.toLowerCase()));
            ['vehicles', 'drivers'].forEach((name) => {
                const page = pages.find((p) => new URL(p.href).pathname.endsWith('/' + name));
                if (page) matches.push({ label: `Search ${name} for “${term}”`, href: page.href + '?search=' + encodeURIComponent(term) });
            });
            return matches;
        },
        go() {
            const first = this.results()[0];
            if (!first) return;
            // Enter on the vehicle search falls through to drivers when only a driver matches.
            const url = new URL(first.href);
            if (url.pathname.endsWith('/vehicles') && url.searchParams.has('search')) url.searchParams.set('quick', '1');
            window.location.href = url.href;
        },
    };
}
</script>

{{-- Alpine.js for interactive components --}}
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

@auth
@include('components.assistant-drawer')
@endauth

@stack('scripts')
</body>
</html>
