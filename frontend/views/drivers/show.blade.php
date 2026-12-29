@extends('layouts.app')

@section('title', $driver->full_name)
@section('page-title', 'Driver Profile & Compliance Vault: ' . $driver->full_name)

@section('content')
<div class="space-y-6">

    {{-- Top Action Bar --}}
    <div class="flex items-center justify-between">
        <a href="{{ route('drivers.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800 flex items-center gap-1">
            &larr; Back to Driver Roster
        </a>
        <div class="flex items-center gap-2">
            @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true) && ! $driver->trashed())
            <a href="{{ route('drivers.edit', $driver) }}" class="px-3 py-1.5 text-xs font-semibold border border-slate-300 bg-white hover:bg-slate-50 rounded-lg text-slate-700 transition">
                Edit Profile
            </a>
            @endif
            @if($driver->isEligibleForDispatch() && in_array(auth()->user()?->role, ['super_admin','fleet_manager','manager','admin'], true))
            <a href="{{ route('trips.dispatch') }}?driver_id={{ $driver->getKey() }}" class="px-3 py-1.5 text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg transition shadow-sm">
                + Assign to Trip
            </a>
            @endif
        </div>
    </div>

    {{-- Hero Summary Card --}}
    <div class="bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-6 border-b border-slate-100">
            <div class="flex items-start gap-4">
                <div class="w-14 h-14 rounded-2xl bg-fleet-700 text-white text-xl font-bold flex items-center justify-center uppercase shadow-md flex-shrink-0">
                    {{ substr($driver->first_name ?? 'D', 0, 1) }}{{ substr($driver->last_name ?? '', 0, 1) }}
                </div>
                <div>
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">{{ $driver->full_name }}</h1>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $driver->compliance_badge_class }}">
                            {{ $driver->compliance_status }}
                        </span>
                    </div>
                    <p class="text-sm text-slate-600 mt-1">
                        Employee ID: <strong class="font-mono text-slate-800">{{ $driver->employee_id }}</strong> &middot; Phone: <strong class="text-slate-800">{{ $driver->contact_phone }}</strong> &middot; Status: <strong class="text-slate-800">{{ $driver->status }}</strong>
                    </p>
                </div>
            </div>

            {{-- Dispatch Eligibility Banner --}}
            <div class="p-3.5 rounded-xl {{ $driver->isEligibleForDispatch() ? 'bg-emerald-50 border border-emerald-200 text-emerald-800' : 'bg-red-50 border border-red-200 text-red-800' }} text-xs max-w-md">
                <div class="flex items-start gap-2.5">
                    @if($driver->isEligibleForDispatch())
                        <svg class="w-5 h-5 text-emerald-600 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <div>
                            <p class="font-bold text-sm text-emerald-900">Dispatch Eligible</p>
                            <p class="text-[11px] text-emerald-700 mt-0.5">Commercial driving license and mandatory medical clearance certificates are valid and up to date.</p>
                        </div>
                    @else
                        <svg class="w-5 h-5 text-red-600 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        <div>
                            <p class="font-bold text-sm text-red-900">Dispatch Prohibited (Non-Compliant)</p>
                            <ul class="list-disc list-inside text-[11px] text-red-700 mt-1 space-y-0.5">
                                @foreach($driver->getComplianceIssues() as $issue)
                                    <li>{{ $issue }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Verification Cards Grid --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 pt-6 text-sm">
            <div class="bg-slate-50 p-3.5 rounded-lg border border-slate-100">
                <span class="text-xs text-slate-500 uppercase font-semibold block">Driving License</span>
                <span class="text-sm font-mono font-bold text-slate-900 block mt-0.5">{{ $driver->license_number }}</span>
                <span class="text-xs text-slate-500 block">Class: {{ $driver->license_class }}</span>
            </div>

            <div class="bg-slate-50 p-3.5 rounded-lg border border-slate-100">
                <span class="text-xs text-slate-500 uppercase font-semibold block">License Expiry</span>
                <span class="text-sm font-bold block mt-0.5 {{ $driver->isLicenseExpired() ? 'text-red-600' : ($driver->isLicenseExpiringSoon(30) ? 'text-amber-600' : 'text-slate-800') }}">
                    {{ $driver->license_expiry ? $driver->license_expiry->format('d M Y') : '—' }}
                </span>
                <span class="text-[11px] text-slate-400 block">
                    {{ $driver->license_expiry ? ($driver->isLicenseExpired() ? 'EXPIRED' : $driver->license_expiry->diffForHumans()) : 'Not set' }}
                </span>
            </div>

            <div class="bg-slate-50 p-3.5 rounded-lg border border-slate-100">
                <span class="text-xs text-slate-500 uppercase font-semibold block">Medical Clearance</span>
                <span class="text-sm font-bold block mt-0.5 {{ $driver->isMedicalClearanceExpired() ? 'text-red-600' : ($driver->isMedicalClearanceExpiringSoon(30) ? 'text-amber-600' : 'text-slate-800') }}">
                    {{ $driver->medical_clearance_expiry ? $driver->medical_clearance_expiry->format('d M Y') : '—' }}
                </span>
                <span class="text-[11px] text-slate-400 block">
                    {{ $driver->medical_clearance_expiry ? ($driver->isMedicalClearanceExpired() ? 'EXPIRED' : $driver->medical_clearance_expiry->diffForHumans()) : 'Not set' }}
                </span>
            </div>

            <div class="bg-slate-50 p-3.5 rounded-lg border border-slate-100">
                <span class="text-xs text-slate-500 uppercase font-semibold block">National ID & Blood</span>
                <span class="text-sm font-mono font-bold text-slate-900 block mt-0.5">NID: {{ $driver->NID }}</span>
                <span class="text-xs text-slate-500 block">Blood Group: <strong>{{ $driver->blood_group ?: 'N/A' }}</strong></span>
            </div>
        </div>
    </div>

    {{-- =========================================================================
         FEATURE 2: COMPLIANCE DOCUMENT VAULT
    ========================================================================= --}}
    <div id="vault" class="space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-lg font-bold text-slate-900 flex items-center gap-2">
                    <svg class="w-5 h-5 text-fleet-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                    Compliance Document Vault
                </h2>
                <p class="text-xs text-slate-500">Secure digital archive of verified NID, Driving License, Medical Clearance, and Training Certificates</p>
            </div>
            <span class="text-xs font-semibold px-3 py-1 rounded-full bg-slate-100 text-slate-700">
                {{ $documents->count() }} Encrypted Document{{ $documents->count() === 1 ? '' : 's' }}
            </span>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

            {{-- Upload Document Form Box --}}
            @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true) && ! $driver->trashed())
            <div class="lg:col-span-1 bg-white p-5 rounded-xl shadow-sm ring-1 ring-slate-200">
                <h3 class="text-sm font-bold text-slate-800 pb-2 border-b border-slate-100 mb-4">
                    Upload Document to Vault
                </h3>

                <form method="POST" action="{{ route('drivers.documents.store', $driver) }}" enctype="multipart/form-data" class="space-y-3.5">
                    @csrf

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Document Classification *</label>
                        <select name="document_type" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-xs focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                            @foreach($documentTypes as $dt)
                            <option value="{{ $dt }}">{{ $dt }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Document / Certificate #</label>
                        <input type="text" name="document_number" placeholder="e.g. LIC-2024-91823"
                               class="w-full border border-slate-300 rounded-lg px-3 py-1.5 text-xs font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Issue Date</label>
                            <input type="date" name="issue_date"
                                   class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Expiry Date</label>
                            <input type="date" name="expiry_date"
                                   class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Select File (PDF, PNG, JPG &le; 10MB) *</label>
                        <input type="file" name="document_file" required accept=".pdf,.png,.jpg,.jpeg"
                               class="w-full text-xs text-slate-500 file:mr-2 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200 cursor-pointer" />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Notes / Verification Remarks</label>
                        <textarea name="notes" rows="2" placeholder="Issuing authority, test score, doctor remarks..."
                                  class="w-full border border-slate-300 rounded-lg p-2 text-xs focus:ring-2 focus:ring-fleet-500 focus:outline-none"></textarea>
                    </div>

                    <button type="submit" class="w-full py-2 bg-fleet-600 hover:bg-fleet-700 text-white rounded-lg text-xs font-bold transition shadow-sm">
                        + Securely Upload to Vault
                    </button>
                </form>
            </div>
            @endif

            {{-- Vault Documents Table --}}
            <div class="{{ in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true) ? 'lg:col-span-2' : 'lg:col-span-3' }} bg-white p-5 rounded-xl shadow-sm ring-1 ring-slate-200">
                <h3 class="text-sm font-bold text-slate-800 pb-2 border-b border-slate-100 mb-4">
                    Archived Compliance Documents
                </h3>

                @if($documents->count() > 0)
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider font-semibold border-b border-slate-200">
                            <tr>
                                <th class="py-2.5 px-3">Document Type</th>
                                <th class="py-2.5 px-3">Document #</th>
                                <th class="py-2.5 px-3">Expiry Date</th>
                                <th class="py-2.5 px-3">Vault Status</th>
                                <th class="py-2.5 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($documents as $doc)
                            <tr class="hover:bg-slate-50 transition">
                                <td class="py-3 px-3">
                                    <div class="flex items-center gap-2">
                                        <div class="p-1.5 bg-blue-50 text-blue-600 rounded">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                        </div>
                                        <div>
                                            <span class="font-bold text-slate-800">{{ $doc->document_type }}</span>
                                            <span class="block text-[10px] text-slate-400">{{ $doc->file_path ? $doc->file_name.' ('.number_format($doc->file_size / 1024, 0).' KB)' : 'No file attached' }}</span>
                                        </div>
                                    </div>
                                </td>

                                <td class="py-3 px-3 font-mono font-medium text-slate-700">
                                    {{ $doc->document_number ?: '—' }}
                                </td>

                                <td class="py-3 px-3 tabular-nums">
                                    @if($doc->expiry_date)
                                        <span class="font-semibold {{ $doc->isExpired() ? 'text-red-600' : ($doc->isExpiringSoon(30) ? 'text-amber-600' : 'text-slate-700') }}">
                                            {{ $doc->expiry_date->format('d M Y') }}
                                        </span>
                                        <span class="block text-[10px] text-slate-400">
                                            {{ $doc->isExpired() ? 'EXPIRED' : $doc->expiry_date->diffForHumans() }}
                                        </span>
                                    @else
                                        <span class="text-slate-400">Lifetime / No Expiry</span>
                                    @endif
                                </td>

                                <td class="py-3 px-3">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $doc->status_badge_class }}">
                                        {{ $doc->computed_status }}
                                    </span>
                                </td>

                                <td class="py-3 px-3 text-right">
                                    <div class="flex items-center justify-end gap-1.5">
                                        @if($doc->file_path)
                                        <a href="{{ route('drivers.documents.download', [$driver, $doc]) }}"
                                           title="Download Document"
                                           class="px-2 py-1 text-xs font-medium text-fleet-700 hover:bg-fleet-50 rounded transition">
                                            Download
                                        </a>
                                        @endif

                                        @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true) && ! $driver->trashed())
                                        <form method="POST" action="{{ route('drivers.documents.destroy', [$driver, $doc]) }}"
                                              onsubmit="return confirm('Remove this document from the vault?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="p-1 text-red-500 hover:text-red-700 rounded transition" title="Delete">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            </button>
                                        </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <div class="text-center py-10 text-slate-400">
                    <svg class="w-10 h-10 mx-auto text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <p class="text-xs font-semibold">No compliance documents uploaded yet.</p>
                    <p class="text-[11px] text-slate-400 mt-0.5">Upload verified licenses, NID, and medical certificates using the form on the left.</p>
                </div>
                @endif
            </div>

        </div>
    </div>

</div>
@endsection

