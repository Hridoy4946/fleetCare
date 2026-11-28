@extends('layouts.app')

@section('title', 'Register Driver')
@section('page-title', 'Feature 2: Register Driver & Initialize Vault')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-lg font-bold text-slate-800">New Driver Onboarding</h2>
            <p class="text-xs text-slate-500">Register driver credentials, commercial license details, and compliance milestones</p>
        </div>
        <a href="{{ route('drivers.index') }}" class="text-sm font-medium text-slate-600 hover:text-slate-900">&larr; Back to Driver Roster</a>
    </div>

    @if($errors->any())
    <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-800 text-sm">
        <p class="font-semibold mb-1">Please correct the following errors:</p>
        <ul class="list-disc list-inside text-xs space-y-0.5">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <form method="POST" action="{{ route('drivers.store') }}" class="space-y-6">
        @csrf

        {{-- Section 1: Personal Identification --}}
        <div class="bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200 space-y-4">
            <h3 class="text-sm font-bold uppercase tracking-wider text-slate-700 pb-2 border-b border-slate-100">
                1. Driver Profile & National Identification
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Employee ID *</label>
                    <input type="text" name="employee_id" value="{{ old('employee_id') }}" required placeholder="e.g. EMP-DRV-010"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">First Name *</label>
                    <input type="text" name="first_name" value="{{ old('first_name') }}" required placeholder="e.g. Tariqul"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Last Name *</label>
                    <input type="text" name="last_name" value="{{ old('last_name') }}" required placeholder="e.g. Islam"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">National ID (NID) *</label>
                    <input type="text" name="NID" value="{{ old('NID') }}" required placeholder="e.g. 19902692518000123"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Mobile Contact Phone *</label>
                    <input type="text" name="contact_phone" value="{{ old('contact_phone') }}" required placeholder="e.g. +8801711223344"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Email Address</label>
                    <input type="email" name="email" value="{{ old('email') }}" placeholder="e.g. driver@fleetcare.app"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Blood Group</label>
                    <select name="blood_group" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                        <option value="">Select Blood Group</option>
                        @foreach($bloodGroups as $bg)
                        <option value="{{ $bg }}" {{ old('blood_group') === $bg ? 'selected' : '' }}>{{ $bg }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Emergency Contact Person</label>
                    <input type="text" name="emergency_contact_name" value="{{ old('emergency_contact_name') }}" placeholder="Spouse / Relative name"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Emergency Contact Phone</label>
                    <input type="text" name="emergency_contact_phone" value="{{ old('emergency_contact_phone') }}" placeholder="+8801811223344"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
            </div>
        </div>

        {{-- Section 2: Commercial Driving License --}}
        <div class="bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200 space-y-4">
            <h3 class="text-sm font-bold uppercase tracking-wider text-slate-700 pb-2 border-b border-slate-100">
                2. Commercial Driving License Compliance
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Driving License Number *</label>
                    <input type="text" name="license_number" value="{{ old('license_number') }}" required placeholder="e.g. DK0192837L"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">License Class Classification *</label>
                    <select name="license_class" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                        @foreach($licenseClasses as $key => $desc)
                        <option value="{{ $key }}" {{ old('license_class', 'Light') === $key ? 'selected' : '' }}>{{ $desc }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">License Expiry Date *</label>
                    <input type="date" name="license_expiry" value="{{ old('license_expiry') }}" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                    <p class="text-[11px] text-slate-400 mt-0.5">AC2: Dispatch is blocked when this date passes.</p>
                </div>
            </div>
        </div>

        {{-- Section 3: Medical Clearance & Status --}}
        <div class="bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200 space-y-4">
            <h3 class="text-sm font-bold uppercase tracking-wider text-slate-700 pb-2 border-b border-slate-100">
                3. Medical Clearance & Roster Status
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Medical Clearance Expiry Date *</label>
                    <input type="date" name="medical_clearance_expiry" value="{{ old('medical_clearance_expiry') }}" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                    <p class="text-[11px] text-slate-400 mt-0.5">Annual mandatory physical and visual fitness check deadline.</p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Roster Operational Status *</label>
                    <select name="status" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                        @foreach($statuses as $st)
                        <option value="{{ $st }}" {{ old('status', 'Active') === $st ? 'selected' : '' }}>
                            {{ $st }} {{ $st === 'Active' ? '(Ready for Trip Assignment)' : '' }}
                        </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Internal Notes</label>
                <textarea name="notes" rows="2" placeholder="Experience history, certifications, special handling training..."
                          class="w-full border border-slate-300 rounded-lg p-3 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">{{ old('notes') }}</textarea>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3 pt-2">
            <a href="{{ route('drivers.index') }}" class="px-5 py-2.5 text-sm font-medium text-slate-600 hover:text-slate-800">Cancel</a>
            <button type="submit" class="px-6 py-2.5 bg-fleet-600 hover:bg-fleet-700 text-white text-sm font-bold rounded-lg shadow-sm transition">
                Register Driver & Open Vault
            </button>
        </div>
    </form>

</div>
@endsection

