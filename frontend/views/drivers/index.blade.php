@extends('layouts.app')

@section('title', 'Driver Registry & Document Vault')
@section('page-title', 'Driver Registry')

@section('content')
<div class="space-y-6">

    {{-- Compliance KPI Summary Cards --}}
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
        <a href="{{ route('drivers.index') }}" class="p-4 bg-white rounded-xl shadow-sm ring-1 ring-slate-200 hover:ring-fleet-400 transition block">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Drivers</span>
            <p class="text-3xl font-bold text-slate-900 mt-1">{{ $stats['total'] }}</p>
            <p class="text-xs text-slate-400 mt-1">Roster size</p>
        </a>

        <a href="{{ route('drivers.index', ['status' => 'Active']) }}" class="p-4 bg-white rounded-xl shadow-sm ring-1 ring-slate-200 hover:ring-slate-400 transition block">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-600">Active Roster</span>
            <p class="text-3xl font-bold text-slate-800 mt-1">{{ $stats['active'] }}</p>
            <p class="text-xs text-slate-400 mt-1">On duty drivers</p>
        </a>

        <a href="{{ route('drivers.index', ['compliance' => 'Compliant']) }}" class="p-4 bg-white rounded-xl shadow-sm ring-1 ring-emerald-200 hover:ring-emerald-400 transition block">
            <span class="text-xs font-semibold uppercase tracking-wider text-emerald-600">Compliant</span>
            <p class="text-3xl font-bold text-emerald-700 mt-1">{{ $stats['compliant'] }}</p>
            <p class="text-xs text-emerald-600 mt-1">Dispatch eligible</p>
        </a>

        <a href="{{ route('drivers.index', ['compliance' => 'Expiring Soon']) }}" class="p-4 bg-white rounded-xl shadow-sm ring-1 ring-amber-200 hover:ring-amber-400 transition block">
            <span class="text-xs font-semibold uppercase tracking-wider text-amber-600">Expiring Soon</span>
            <p class="text-3xl font-bold text-amber-700 mt-1">{{ $stats['expiring_soon'] }}</p>
            <p class="text-xs text-amber-600 mt-1">Renewal required (&le;30d)</p>
        </a>

        <a href="{{ route('drivers.index', ['compliance' => 'Non-Compliant']) }}" class="p-4 bg-white rounded-xl shadow-sm ring-1 ring-red-200 hover:ring-red-400 transition block col-span-2 md:col-span-1">
            <span class="text-xs font-semibold uppercase tracking-wider text-red-600">Non-Compliant</span>
            <p class="text-3xl font-bold text-red-700 mt-1">{{ $stats['non_compliant'] }}</p>
            <p class="text-xs text-red-600 mt-1">Dispatch blocked</p>
        </a>
    </div>

    {{-- Filter Bar --}}
    <div class="bg-white p-4 rounded-xl shadow-sm ring-1 ring-slate-200">
        <form method="GET" action="{{ route('drivers.index') }}" class="flex flex-col md:flex-row gap-3 items-center justify-between">
            <div class="flex flex-wrap gap-2 items-center w-full md:w-auto">
                <div class="relative flex-1 md:w-64">
                    <input type="text" name="search" value="{{ request('search') }}"
                           placeholder="Search name, NID, license, phone..."
                           class="w-full pl-9 pr-3 py-2 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>

                <select name="status" class="border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                    <option value="">All Driver Statuses</option>
                    @foreach(\App\Models\Driver::STATUSES as $status)
                    <option value="{{ $status }}" {{ request('status') === $status ? 'selected' : '' }}>{{ $status }}</option>
                    @endforeach
                </select>

                <select name="license_class" class="border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                    <option value="">All License Classes</option>
                    @foreach($licenseClasses as $key => $label)
                    <option value="{{ $key }}" {{ request('license_class') === $key ? 'selected' : '' }}>{{ $key }}</option>
                    @endforeach
                </select>

                <button type="submit" class="px-4 py-2 bg-slate-800 text-white rounded-lg text-sm font-medium hover:bg-slate-900 transition">
                    Filter
                </button>
                @if(request()->anyFilled(['search', 'status', 'license_class', 'compliance']))
                <a href="{{ route('drivers.index') }}" class="text-xs text-slate-500 hover:text-slate-800">Clear</a>
                @endif
            </div>

            @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
            <a href="{{ route('drivers.create') }}" class="w-full md:w-auto flex items-center justify-center gap-2 px-4 py-2 bg-fleet-600 text-white rounded-lg text-sm font-semibold hover:bg-fleet-700 transition shadow-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Register New Driver
            </a>
            @endif
        </form>
    </div>

    {{-- Driver Registry Table --}}
    <x-data-table :headers="['Driver Profile', 'License & NID', 'License Expiry', 'Medical Clearance', 'Vault Documents', 'Compliance Status', 'Actions']">
        @forelse($drivers as $driver)
        <tr class="hover:bg-slate-50 text-sm transition">
            <td class="px-4 py-3">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-full bg-slate-200 text-slate-700 font-bold flex items-center justify-center text-xs uppercase flex-shrink-0">
                        {{ substr($driver->first_name ?? 'D', 0, 1) }}{{ substr($driver->last_name ?? '', 0, 1) }}
                    </div>
                    <div>
                        <a href="{{ route('drivers.show', $driver) }}" class="font-bold text-slate-900 hover:text-fleet-700 hover:underline">
                            {{ $driver->full_name }}
                        </a>
                        <span class="block text-xs text-slate-400 font-mono">ID: {{ $driver->employee_id }} &middot; {{ $driver->contact_phone }}</span>
                    </div>
                </div>
            </td>

            <td class="px-4 py-3">
                <span class="font-mono font-bold text-slate-800 text-xs">{{ $driver->license_number }}</span>
                <span class="block text-xs text-slate-500">Class {{ $driver->license_class }} &middot; NID: {{ $driver->NID }}</span>
            </td>

            <td class="px-4 py-3">
                @if($driver->isLicenseExpired())
                    <span class="inline-flex items-center text-xs font-bold text-red-600">
                        <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        Expired: {{ $driver->license_expiry->format('d M Y') }}
                    </span>
                @elseif($driver->isLicenseExpiringSoon(30))
                    <span class="inline-flex items-center text-xs font-bold text-amber-600">
                        Expires in {{ (int) now()->startOfDay()->diffInDays($driver->license_expiry->copy()->startOfDay(), false) }}d ({{ $driver->license_expiry->format('d M') }})
                    </span>
                @else
                    <span class="text-xs text-slate-700 tabular-nums">
                        {{ $driver->license_expiry ? $driver->license_expiry->format('d M Y') : '—' }}
                    </span>
                @endif
            </td>

            <td class="px-4 py-3">
                @if($driver->isMedicalClearanceExpired())
                    <span class="inline-flex items-center text-xs font-bold text-red-600">
                        Expired: {{ $driver->medical_clearance_expiry->format('d M Y') }}
                    </span>
                @elseif($driver->isMedicalClearanceExpiringSoon(30))
                    <span class="text-xs font-semibold text-amber-600">
                        Expires in {{ (int) now()->startOfDay()->diffInDays($driver->medical_clearance_expiry->copy()->startOfDay(), false) }}d
                    </span>
                @else
                    <span class="text-xs text-slate-700 tabular-nums">
                        {{ $driver->medical_clearance_expiry ? $driver->medical_clearance_expiry->format('d M Y') : '—' }}
                    </span>
                @endif
            </td>

            <td class="px-4 py-3">
                <a href="{{ route('drivers.show', $driver) }}#vault" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-medium bg-slate-100 text-slate-700 hover:bg-slate-200 transition">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    {{ $driver->documents->count() }} file{{ $driver->documents->count() === 1 ? '' : 's' }}
                </a>
            </td>

            <td class="px-4 py-3">
                @if($driver->isEligibleForDispatch())
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">
                        <span class="w-1.5 h-1.5 mr-1.5 rounded-full bg-emerald-500"></span> Eligible
                    </span>
                @else
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-red-100 text-red-800 border border-red-300"
                          title="{{ implode(' | ', $driver->getComplianceIssues()) }}">
                        <span class="w-1.5 h-1.5 mr-1.5 rounded-full bg-red-500"></span> Blocked
                    </span>
                @endif
            </td>

            <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                    <a href="{{ route('drivers.show', $driver) }}" class="px-2 py-1 text-xs font-semibold text-fleet-700 hover:bg-fleet-50 rounded transition">Vault & Profile</a>
                    @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true) && ! $driver->trashed())
                    <a href="{{ route('drivers.edit', $driver) }}" class="px-2 py-1 text-xs font-medium text-slate-600 hover:bg-slate-100 rounded transition">Edit</a>
                    @endif
                </div>
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="7" class="px-4 py-12 text-center text-slate-400">
                <svg class="w-12 h-12 mx-auto text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                No drivers registered yet.
            </td>
        </tr>
        @endforelse
    </x-data-table>

    <div>{{ $drivers->links() }}</div>

</div>
@endsection
