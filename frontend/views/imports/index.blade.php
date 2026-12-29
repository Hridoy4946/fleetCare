@extends('layouts.app')

@section('title', 'Bulk Import')
@section('page-title', 'Bulk Asset & Fleet Data Import')

@section('content')
<div class="space-y-6 max-w-4xl">

    {{-- Instructions Card --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 space-y-3">
        <h2 class="text-base font-semibold text-slate-800">How it works</h2>
        <ol class="list-decimal list-inside space-y-1 text-sm text-slate-600">
            <li>Select the import type (Vehicles or Drivers).</li>
            <li>Download the sample CSV template so you know the exact column headers.</li>
            <li>Fill in your data (one asset per row). Save as <strong>.csv</strong> (UTF-8).</li>
            <li>Upload the file. Valid rows are imported immediately; invalid rows are reported with exact reasons.</li>
            <li>Use <strong>Dry Run</strong> to preview what would be imported without persisting anything.</li>
        </ol>
        <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
            ⚠ Excel (.xlsx / .xls) is not supported — please export your spreadsheet as <strong>CSV</strong> before uploading.
        </p>
    </div>

    {{-- Template Downloads --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <h2 class="text-base font-semibold text-slate-800 mb-3">Sample CSV Templates</h2>
        <div class="flex flex-wrap gap-3">
            <a href="{{ route('imports.template', ['type' => 'vehicle']) }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-fleet-50 border border-fleet-200 text-fleet-700 rounded-lg text-sm font-medium hover:bg-fleet-100 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                Vehicle Template
            </a>
            <a href="{{ route('imports.template', ['type' => 'driver']) }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-fleet-50 border border-fleet-200 text-fleet-700 rounded-lg text-sm font-medium hover:bg-fleet-100 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                Driver Template
            </a>
        </div>
    </div>

    {{-- Upload Form --}}
    @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <h2 class="text-base font-semibold text-slate-800 mb-4">Upload CSV File</h2>

        @if($errors->any())
        <div class="rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-800 mb-4">
            <ul class="list-disc list-inside space-y-1">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
        @endif

        <form method="POST" action="{{ route('imports.store') }}" enctype="multipart/form-data" class="space-y-4">
            @csrf

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Import Type <span class="text-red-500">*</span></label>
                    <select name="import_type" required
                            class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500">
                        <option value="">— Select type —</option>
                        @foreach($types as $type)
                        <option value="{{ $type }}" @selected(old('import_type') === $type)>
                            {{ ucfirst($type) }}s
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">CSV File <span class="text-red-500">*</span></label>
                    <input type="file" name="file" accept=".csv,text/csv" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm bg-white focus:ring-2 focus:ring-fleet-500">
                </div>

                <div class="sm:col-span-2 flex items-center gap-2">
                    <input type="checkbox" name="dry_run" id="dry_run" value="1" class="rounded border-slate-300" @if(old('dry_run')) checked @endif>
                    <label for="dry_run" class="text-sm text-slate-700">
                        <strong>Dry Run</strong> — Validate and preview only, do not persist any records
                    </label>
                </div>
            </div>

            <button type="submit"
                    class="px-5 py-2 bg-fleet-600 text-white rounded-lg text-sm font-semibold hover:bg-fleet-700 transition-colors">
                Upload &amp; Import
            </button>
        </form>
    </div>
    @else
    <div class="bg-slate-50 rounded-xl border border-slate-200 p-4 text-sm text-slate-600">
        Read-only access — CSV uploads are restricted to operational staff.
    </div>
    @endif

    {{-- Import Result Summary --}}
    @if(session('import_summary'))
    @php
        $summary = session('import_summary');
        $isDryRun = session('import_dry_run');
        $hasErrors = count($summary['errors']) > 0;
    @endphp

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 space-y-4">

        <div class="flex items-center justify-between">
            <h2 class="text-base font-semibold text-slate-800">
                Import Result
                @if($isDryRun)
                <span class="ml-2 text-xs bg-amber-100 text-amber-800 border border-amber-300 rounded-full px-2 py-0.5">DRY RUN</span>
                @endif
            </h2>
            <span class="text-xs text-slate-500 uppercase">{{ ucfirst($summary['type']) }}</span>
        </div>

        {{-- KPI Summary --}}
        <div class="grid grid-cols-3 gap-4">
            <div class="text-center border border-slate-200 rounded-lg py-3">
                <p class="text-2xl font-bold text-slate-800">{{ $summary['total_rows'] }}</p>
                <p class="text-xs text-slate-500 mt-0.5">Total Rows</p>
            </div>
            <div class="text-center border border-green-200 rounded-lg py-3 bg-green-50">
                <p class="text-2xl font-bold text-green-700">{{ $summary['imported_count'] }}</p>
                <p class="text-xs text-green-600 mt-0.5">{{ $isDryRun ? 'Would Import' : 'Imported' }}</p>
            </div>
            <div class="text-center border {{ $summary['failed_count'] > 0 ? 'border-red-200 bg-red-50' : 'border-slate-200' }} rounded-lg py-3">
                <p class="text-2xl font-bold {{ $summary['failed_count'] > 0 ? 'text-red-700' : 'text-slate-400' }}">{{ $summary['failed_count'] }}</p>
                <p class="text-xs {{ $summary['failed_count'] > 0 ? 'text-red-600' : 'text-slate-400' }} mt-0.5">Failed / Skipped</p>
            </div>
        </div>

        {{-- Success banner --}}
        @if(! $hasErrors && $summary['imported_count'] > 0)
        <div class="rounded-lg bg-green-50 border border-green-200 px-4 py-3 text-sm text-green-800">
            ✓ {{ $isDryRun ? 'Dry run complete —' : '' }} All {{ $summary['imported_count'] }} {{ $summary['type'] }}(s) {{ $isDryRun ? 'are valid and would be' : 'were' }} imported successfully.
        </div>
        @endif

        {{-- Error Table --}}
        @if($hasErrors)
        <div>
            <h3 class="text-sm font-semibold text-slate-700 mb-2">Failed Rows — Detailed Reasons</h3>
            <div class="border border-slate-200 rounded-lg overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-semibold text-slate-600 uppercase w-16">Row</th>
                            <th class="px-4 py-2 text-left text-xs font-semibold text-slate-600 uppercase w-40">Identifier</th>
                            <th class="px-4 py-2 text-left text-xs font-semibold text-slate-600 uppercase">Validation Errors</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($summary['errors'] as $err)
                        <tr class="hover:bg-red-50">
                            <td class="px-4 py-2 font-mono text-slate-700">{{ $err['row'] }}</td>
                            <td class="px-4 py-2 font-mono text-xs text-slate-700 truncate max-w-[10rem]">{{ $err['identifier'] }}</td>
                            <td class="px-4 py-2">
                                <ul class="list-disc list-inside space-y-0.5 text-red-700 text-xs">
                                    @foreach($err['reasons'] as $reason)
                                    <li>{{ $reason }}</li>
                                    @endforeach
                                </ul>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

    </div>
    @endif

</div>
@endsection
