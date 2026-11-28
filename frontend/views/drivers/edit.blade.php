@extends('layouts.app')

@section('title', 'Edit ' . $driver->full_name)
@section('page-title', 'Edit Driver Profile: ' . $driver->full_name)

@section('content')
<div class="max-w-4xl mx-auto space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-lg font-bold text-slate-800">Edit Driver Profile</h2>
            <p class="text-xs text-slate-500">Update contact, license credentials, and compliance parameters for {{ $driver->full_name }}</p>
        </div>
        <a href="{{ route('drivers.show', $driver) }}" class="text-sm font-medium text-slate-600 hover:text-slate-900">&larr; Back to Profile</a>
    </div>

    @if($errors->any())
    <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-800 text-sm">
        <p class="font-semibold mb-1">Please fix the validation errors below:</p>
        <ul class="list-disc list-inside text-xs space-y-0.5">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <form method="POST" action="{{ route('drivers.update', $driver) }}" class="space-y-6">
        @csrf
        @method('PUT')

        {{-- Section 1: Personal Identification --}}
        <div class="bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200 space-y-4">
            <h3 class="text-sm font-bold uppercase tracking-wider text-slate-700 pb-2 border-b border-slate-100">
                1. Driver Profile & Contact Details
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Employee ID</label>
                    <input type="text" value="{{ $driver->employee_id }}" disabled
                           class="w-full border border-slate-200 bg-slate-50 text-slate-500 rounded-lg px-3 py-2 text-sm font-mono cursor-not-allowed" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">First Name *</label>
                    <input type="text" name="first_name" value="{{ old('first_name', $driver->first_name) }}" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Last Name *</label>
                    <input type="text" name="last_name" value="{{ old('last_name', $driver->last_name) }}" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">National ID (NID) *</label>
                    <input type="text" name="NID" value="{{ old('NID', $driver->NID) }}" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Mobile Contact Phone *</label>
                    <input type="text" name="contact_phone" value="{{ old('contact_phone', $driver->contact_phone) }}" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Email Address</label>
                    <input type="email" name="email" value="{{ old('email', $driver->email) }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Blood Group</label>
                    <select name="blood_group" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                        <option value="">Select Blood Group</option>
                        @foreach($bloodGroups as $bg)
                        <option value="{{ $bg }}" {{ old('blood_group', $driver->blood_group) === $bg ? 'selected' : '' }}>{{ $bg }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Emergency Contact Person</label>
                    <input type="text" name="emergency_contact_name" value="{{ old('emergency_contact_name', $driver->emergency_contact_name) }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Emergency Contact Phone</label>
                    <input type="text" name="emergency_contact_phone" value="{{ old('emergency_contact_phone', $driver->emergency_contact_phone) }}"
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
                    <input type="text" name="license_number" value="{{ old('license_number', $driver->license_number) }}" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">License Class *</label>
                    <select name="license_class" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                        @foreach($licenseClasses as $key => $desc)
                        <option value="{{ $key }}" {{ old('license_class', $driver->license_class) === $key ? 'selected' : '' }}>{{ $desc }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">License Expiry Date *</label>
                    <input type="date" name="license_expiry" value="{{ old('license_expiry', optional($driver->license_expiry)->format('Y-m-d')) }}" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
            </div>
        </div>

        {{-- Section 3: Medical & Status --}}
        <div class="bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200 space-y-4">
            <h3 class="text-sm font-bold uppercase tracking-wider text-slate-700 pb-2 border-b border-slate-100">
                3. Medical Clearance & Roster Status
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Medical Clearance Expiry Date *</label>
                    <input type="date" name="medical_clearance_expiry" value="{{ old('medical_clearance_expiry', optional($driver->medical_clearance_expiry)->format('Y-m-d')) }}" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Roster Status *</label>
                    <select name="status" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                        @foreach($statuses as $st)
                        <option value="{{ $st }}" {{ old('status', $driver->status) === $st ? 'selected' : '' }}>{{ $st }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Notes</label>
                <textarea name="notes" rows="2" class="w-full border border-slate-300 rounded-lg p-3 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">{{ old('notes', $driver->notes) }}</textarea>
            </div>
        </div>

        <div class="flex items-center justify-between pt-2">
            <button type="button" onclick="if(confirm('Are you sure you want to retire this driver?')){ document.getElementById('retire-driver-form').submit(); }"
                    class="px-4 py-2 text-xs font-semibold text-red-600 hover:text-red-800 hover:bg-red-50 rounded-lg transition">
                Retire Driver
            </button>

            <div class="flex items-center gap-3">
                <a href="{{ route('drivers.show', $driver) }}" class="px-5 py-2.5 text-sm font-medium text-slate-600 hover:text-slate-800">Cancel</a>
                <button type="submit" class="px-6 py-2.5 bg-fleet-600 hover:bg-fleet-700 text-white text-sm font-bold rounded-lg shadow-sm transition">
                    Save Changes
                </button>
            </div>
        </div>
    </form>

    <form id="retire-driver-form" method="POST" action="{{ route('drivers.destroy', $driver) }}" class="hidden">
        @csrf
        @method('DELETE')
    </form>

</div>
@endsection

