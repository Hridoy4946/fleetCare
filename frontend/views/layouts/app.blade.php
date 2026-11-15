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
            </a>
            <a href="{{ url('/trips/dispatch') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium hover:bg-fleet-800 transition">
                <svg class="w-5 h-5 text-fleet-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                Trip Dispatch
            </a>
            <a href="{{ url('/maintenance') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium hover:bg-fleet-800 transition">
                <svg class="w-5 h-5 text-fleet-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                Maintenance & WOs
            </a>
            @if(auth()->check() && in_array(auth()->user()->role, [
                'fleet_manager', 'manager', 'admin'
            ], true))
                <a href="{{ route('vendors.index') }}"
                class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-white hover:bg-blue-700 {{ request()->routeIs('vendors.*') ? 'bg-blue-700' : '' }}">
                    <span aria-hidden="true">🏪</span>
                    <span>Vendors & Repair Shops</span>
                </a>
                <a href="{{ route('inventory.index') }}"
                class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-white hover:bg-blue-700 {{ request()->routeIs('inventory.*') ? 'bg-blue-700' : '' }}">
                    <span aria-hidden="true">📦</span>
                    <span>Spare Parts Inventory</span>
                </a>
                @foreach(['maintenance-alerts.index'=>'Maintenance Alerts','inventory.reorder'=>'Reorder Alerts','inventory.ledger'=>'Warehouse Ledger','tires.index'=>'Tire Lifecycle'] as $navRoute=>$navLabel)
                <a href="{{ route($navRoute) }}" class="flex px-3 py-2 rounded-lg text-sm font-medium hover:bg-blue-700 {{ request()->routeIs($navRoute) ? 'bg-blue-700' : '' }}">{{ $navLabel }}</a>
                @endforeach
            @endif            

            <p class="px-3 pt-4 text-xs font-semibold uppercase tracking-wider text-fleet-400">Reports</p>
            <a href="{{ url('/analytics') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium hover:bg-fleet-800 transition">
                <svg class="w-5 h-5 text-fleet-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                Analytics & Cost/KM
            </a>
            <a href="{{ url('/audit-logs') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium hover:bg-fleet-800 transition">
                <svg class="w-5 h-5 text-fleet-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Audit Trail
            </a>
        </nav>

        {{-- Footer User Profile --}}
        <div class="border-t border-fleet-800 px-4 py-3 flex items-center justify-between">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-8 h-8 rounded-full bg-fleet-700 flex items-center justify-center font-bold text-xs uppercase">
                    FC
                </div>
                <div class="truncate text-xs">
                    <p class="font-semibold text-white truncate">{{ auth()->user()?->name }}</p>
                    <p class="text-fleet-400 truncate">{{ auth()->user()?->email }}</p>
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

