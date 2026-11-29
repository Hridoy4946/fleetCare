<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-100">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>@yield('title', 'FleetCare') — Enterprise Fleet & Telematics</title>

    {{-- Fonts --}}
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

    {{-- Tailwind CSS CDN + Local Compiled Assets via Vite --}}
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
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
                        sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                    }
                }
            }
        }
    </script>

    @stack('styles')
</head>

<body class="h-full font-sans antialiased text-slate-900 bg-slate-100">

<div class="flex h-screen overflow-hidden">

    {{-- ================================================================
         ENTERPRISE SIDEBAR
    ================================================================ --}}
    <aside id="sidebar" class="flex flex-col w-64 bg-fleet-900 text-white shadow-xl flex-shrink-0">

        {{-- Logo & Brand --}}
        <div class="flex items-center gap-3 px-6 py-5 border-b border-fleet-800">
            <div class="flex items-center justify-center w-10 h-10 rounded-xl bg-fleet-600 shadow-md">
                <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10l1.5 1M13 16H3m10 0h4m2 0l1.5-1V11l-2-4H13v9m0 0h1"/>
                </svg>
            </div>
            <div>
                <span class="text-lg font-bold tracking-tight">FleetCare</span>
                <p class="text-xs text-fleet-300 font-medium">Enterprise Telematics</p>
            </div>
        </div>

        {{-- Nav Items --}}
        <nav class="flex-1 overflow-y-auto py-4 px-3 space-y-1">
            <p class="px-3 text-xs font-semibold uppercase tracking-wider text-fleet-400">Main</p>
            <a href="{{ url('/dashboard') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium hover:bg-fleet-800 transition">
                <svg class="w-5 h-5 text-fleet-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                Dashboard
            </a>

            <p class="px-3 pt-4 text-xs font-semibold uppercase tracking-wider text-fleet-400">Fleet Operations</p>
            <a href="{{ url('/vehicles') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium hover:bg-fleet-800 transition">
                <svg class="w-5 h-5 text-fleet-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H4a2 2 0 01-2-2V6a2 2 0 012-2h12a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-5a2 2 0 00-2-2H10a2 2 0 00-2 2v5a2 2 0 002 2z"/></svg>
                Vehicles
            </a>
            <a href="{{ url('/drivers') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium hover:bg-fleet-800 transition">
                <svg class="w-5 h-5 text-fleet-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                Drivers
<<<<<<< Updated upstream
            </a>
            <a href="{{ url('/trips/dispatch') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium hover:bg-fleet-800 transition">
                <svg class="w-5 h-5 text-fleet-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                Trip Dispatch
            </a>
            <a href="{{ url('/maintenance') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium hover:bg-fleet-800 transition">
                <svg class="w-5 h-5 text-fleet-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                Maintenance & WOs
            </a>

            <p class="px-3 pt-4 text-xs font-semibold uppercase tracking-wider text-fleet-400">Reports</p>
            <a href="{{ url('/analytics') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium hover:bg-fleet-800 transition">
                <svg class="w-5 h-5 text-fleet-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                Analytics & Cost/KM
            </a>
            <a href="{{ url('/audit-logs') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium hover:bg-fleet-800 transition">
                <svg class="w-5 h-5 text-fleet-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Audit Trail
            </a>
=======
            </x-nav-link>

            @endif

            {{-- Feature 6: clients see their own requests; Fleet Managers review all requests. --}}
            @if(in_array(auth()->user()?->role, ['internal_client', 'client', 'fleet_manager']))
            <x-nav-link href="{{ route('bookings.index') }}" :active="request()->routeIs('bookings.*')">
                {{ auth()->user()->role === 'fleet_manager' ? 'Client Booking Queue' : 'My Transport Bookings' }}
            </x-nav-link>
            @endif

            @if(!in_array(auth()->user()?->role, ['internal_client', 'client']))
            {{-- Section: Operations --}}
            <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-widest text-fleet-400">Operations</p>

            @if(auth()->user()?->role === 'fleet_manager')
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

            @if(in_array(auth()->user()?->role, ['fleet_manager', 'driver'], true))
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

            @if(in_array(auth()->user()?->role, ['super_admin', 'fleet_manager', 'maintenance_staff', 'finance', 'manager', 'admin']))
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

            {{-- Section: Analytics --}}
            <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-widest text-fleet-400">Analytics</p>

            <x-nav-link href="{{ route('analytics.index') }}" :active="request()->routeIs('analytics.index')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>
                Dashboard
            </x-nav-link>

            <x-nav-link href="{{ route('analytics.cost-per-km') }}" :active="request()->routeIs('analytics.cost-per-km')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                Cost per KM
            </x-nav-link>

            <x-nav-link href="{{ route('analytics.fuel-efficiency') }}" :active="request()->routeIs('analytics.fuel-efficiency')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                </svg>
                Fuel Efficiency
            </x-nav-link>

            <x-nav-link href="{{ route('analytics.expiry-alerts') }}" :active="request()->routeIs('analytics.expiry-alerts')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                </svg>
                Expiry Alerts
            </x-nav-link>

            {{-- Feature 15: Insurance Policies --}}
            <x-nav-link href="{{ route('insurance.index') }}" :active="request()->routeIs('insurance.*')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                </svg>
                Insurance Policies
            </x-nav-link>

            {{-- Section: Administration --}}
            @if(auth()->user()?->role === 'super_admin' || auth()->user()?->role === 'fleet_manager')
            <p class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-widest text-fleet-400">Administration</p>

            <x-nav-link href="{{ route('audit-logs.index') }}" :active="request()->routeIs('audit-logs.*')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                Audit Logs
            </x-nav-link>

            {{-- Feature 19: Bulk Import --}}
            <x-nav-link href="{{ route('imports.index') }}" :active="request()->routeIs('imports.*')">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                </svg>
                Bulk Import
            </x-nav-link>
            @endif

            @endif {{-- end non-client navigation --}}
>>>>>>> Stashed changes
        </nav>

        {{-- Footer User Profile --}}
        <div class="border-t border-fleet-800 px-4 py-3 flex items-center justify-between">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-8 h-8 rounded-full bg-fleet-700 flex items-center justify-center font-bold text-xs uppercase">
                    FC
                </div>
                <div class="truncate text-xs">
                    <p class="font-semibold text-white truncate">Fleet Manager</p>
                    <p class="text-fleet-400 truncate">admin@fleetcare.app</p>
                </div>
            </div>
        </div>
    </aside>

    {{-- ================================================================
         TOP NAVIGATION BAR & MAIN VIEW CONTAINER
    ================================================================ --}}
    <div class="flex flex-col flex-1 overflow-hidden">

        <header class="bg-white border-b border-slate-200 px-6 py-4 flex items-center justify-between shadow-sm">
            <div>
                <h1 class="text-xl font-bold text-slate-800">@yield('page-title', 'FleetCare Portal')</h1>
                <p class="text-xs text-slate-500">Enterprise Vehicle Fleet Management & Telematics</p>
            </div>
            <div class="flex items-center gap-4">
                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-emerald-100 text-emerald-800">
                    <span class="w-2 h-2 mr-1.5 rounded-full bg-emerald-500"></span> MongoDB Connected
                </span>
            </div>
        </header>

        {{-- Flash Messages --}}
        <div class="px-6 pt-4 space-y-2">
            @if(session('success'))
            <div class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">
                {{ session('success') }}
            </div>
            @endif

            @if(session('error'))
            <div class="p-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm">
                {{ session('error') }}
            </div>
            @endif
        </div>

        {{-- Content Area --}}
        <main class="flex-1 overflow-y-auto px-6 py-4">
            @yield('content')
        </main>

    </div>

</div>

<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
@stack('scripts')
</body>
</html>

