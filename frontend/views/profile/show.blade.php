@extends('layouts.app')

@section('title', 'My Account')
@section('page-title', 'Account Details')

@section('content')
<div class="max-w-3xl space-y-6">

    {{-- Account Summary Card --}}
    <div class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-6">
        <div class="flex flex-wrap items-center gap-4">
            <div class="flex-shrink-0 w-16 h-16 rounded-full bg-fleet-600 text-white flex items-center justify-center text-2xl font-bold uppercase shadow">
                {{ substr($user->name, 0, 1) }}
            </div>
            <div class="flex-1 min-w-0">
                <h2 class="text-xl font-bold text-slate-900 truncate">{{ $user->name }}</h2>
                <p class="text-sm text-slate-500 truncate">{{ $user->email }}</p>
                <div class="mt-2 flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-fleet-100 text-fleet-800 capitalize">
                        {{ str_replace('_', ' ', $user->role) }}
                    </span>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $user->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' }}">
                        {{ $user->is_active ? 'Active' : 'Inactive' }}
                    </span>
                    @if($user->department)
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-700">
                        {{ $user->department }}
                    </span>
                    @endif
                </div>
            </div>
        </div>

        <dl class="mt-6 grid grid-cols-1 sm:grid-cols-2 gap-4 pt-5 border-t border-slate-100 text-sm">
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-400">User ID</dt>
                <dd class="mt-1 font-mono text-xs text-slate-700 break-all">{{ $user->getKey() }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-400">Email Address</dt>
                <dd class="mt-1 text-slate-800">{{ $user->email }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-400">Member Since</dt>
                <dd class="mt-1 text-slate-800">{{ $user->created_at?->format('d M Y, H:i') ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-400">Last Updated</dt>
                <dd class="mt-1 text-slate-800">{{ $user->updated_at?->format('d M Y, H:i') ?? '—' }}</dd>
            </div>
        </dl>
    </div>

    {{-- Linked Driver Profile (only for drivers) --}}
    @if($driverProfile)
    <div class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-6">
        <h3 class="text-base font-semibold text-slate-800 mb-4">Driver Profile</h3>
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-400">Employee ID</dt>
                <dd class="mt-1 font-mono text-slate-800">{{ $driverProfile->employee_id ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-400">License Number</dt>
                <dd class="mt-1 font-mono text-slate-800">{{ $driverProfile->license_number ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-400">License Expiry</dt>
                <dd class="mt-1 text-slate-800">{{ $driverProfile->license_expiry ? \Carbon\Carbon::parse($driverProfile->license_expiry)->format('d M Y') : '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-400">Medical Clearance Expiry</dt>
                <dd class="mt-1 text-slate-800">{{ $driverProfile->medical_clearance_expiry ? \Carbon\Carbon::parse($driverProfile->medical_clearance_expiry)->format('d M Y') : '—' }}</dd>
            </div>
        </dl>
    </div>
    @endif

    {{-- Edit Account Details --}}
    <div class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-6">
        <h3 class="text-base font-semibold text-slate-800 mb-4">Edit Account Details</h3>
        <form method="POST" action="{{ route('profile.update') }}" class="space-y-4">
            @csrf
            @method('PATCH')
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="profile_name" class="block text-sm font-medium text-slate-700 mb-1">Full Name</label>
                    <input id="profile_name" type="text" name="name" value="{{ old('name', $user->name) }}" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label for="profile_department" class="block text-sm font-medium text-slate-700 mb-1">Department</label>
                    <input id="profile_department" type="text" name="department" value="{{ old('department', $user->department) }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
            </div>
            <div class="flex justify-end">
                <button type="submit"
                        class="px-5 py-2 text-sm font-semibold bg-fleet-600 text-white rounded-lg hover:bg-fleet-700 transition">
                    Save Changes
                </button>
            </div>
        </form>
    </div>

    {{-- Change Password --}}
    <div class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-6">
        <h3 class="text-base font-semibold text-slate-800 mb-4">Change Password</h3>
        <form method="POST" action="{{ route('profile.password') }}" class="space-y-4">
            @csrf
            @method('PUT')
            <div>
                <label for="current_password" class="block text-sm font-medium text-slate-700 mb-1">Current Password</label>
                <input id="current_password" type="password" name="current_password" autocomplete="current-password" required
                       class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="new_password" class="block text-sm font-medium text-slate-700 mb-1">New Password</label>
                    <input id="new_password" type="password" name="password" autocomplete="new-password" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label for="password_confirmation" class="block text-sm font-medium text-slate-700 mb-1">Confirm New Password</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
            </div>
            <div class="flex justify-end">
                <button type="submit"
                        class="px-5 py-2 text-sm font-semibold bg-slate-800 text-white rounded-lg hover:bg-slate-900 transition">
                    Update Password
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
