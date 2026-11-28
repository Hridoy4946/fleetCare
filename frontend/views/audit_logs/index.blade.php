@extends('layouts.app')
@section('title', 'Audit Logs')
@section('page-title', 'System Audit Trail')

@section('content')
<div class="space-y-5">

    {{-- Top Bar: Summary & Compliance Export --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm text-slate-600">
                Immutable administrative &amp; operational activity log. Showing
                <span class="font-semibold text-slate-800">{{ $logs->total() }}</span>
                event{{ $logs->total() === 1 ? '' : 's' }}.
            </p>
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('audit-logs.export', array_merge(request()->query(), ['format' => 'csv'])) }}"
               class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white border border-slate-300 text-slate-700 rounded-lg text-xs font-semibold hover:bg-slate-50 transition">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                Export CSV
            </a>
            <a href="{{ route('audit-logs.export', array_merge(request()->query(), ['format' => 'json'])) }}"
               class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white border border-slate-300 text-slate-700 rounded-lg text-xs font-semibold hover:bg-slate-50 transition">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                Export JSON
            </a>
        </div>
    </div>

    {{-- Filter bar --}}
    <form method="GET" action="{{ route('audit-logs.index') }}"
          class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 px-5 py-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
        <div class="lg:col-span-2">
            <label class="block text-xs font-medium text-slate-600 mb-1">Keyword / Summary</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Search action, entity ID, actor…"
                   class="w-full border border-slate-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Entity</label>
            <select name="entity" class="w-full border border-slate-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                <option value="">All Entities</option>
                @foreach($entities as $e)
                <option value="{{ $e }}" @selected(request('entity') === $e)>{{ $e }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Action</label>
            <input type="text" name="action" value="{{ request('action') }}" placeholder="e.g. trip.cancelled"
                   class="w-full border border-slate-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Actor</label>
            <input type="text" name="actor" value="{{ request('actor') }}" placeholder="Name or role"
                   class="w-full border border-slate-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
        </div>
        <div class="flex gap-2">
            <div class="flex-1">
                <label class="block text-xs font-medium text-slate-600 mb-1">From</label>
                <input type="date" name="from" value="{{ request('from') }}"
                       class="w-full border border-slate-300 rounded-lg px-2 py-1.5 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
            </div>
            <div class="flex-1">
                <label class="block text-xs font-medium text-slate-600 mb-1">To</label>
                <input type="date" name="to" value="{{ request('to') }}"
                       class="w-full border border-slate-300 rounded-lg px-2 py-1.5 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
            </div>
        </div>
        <div class="lg:col-span-6 flex items-center gap-3 pt-1">
            <button type="submit" class="px-4 py-1.5 text-sm font-medium bg-fleet-600 text-white rounded-lg hover:bg-fleet-700 transition">
                Apply Filters
            </button>
            <a href="{{ route('audit-logs.index') }}" class="text-sm text-slate-500 hover:text-slate-700">Reset</a>
        </div>
    </form>

    <x-data-table :headers="['Timestamp', 'Actor', 'Action', 'Entity', 'Summary', 'IP', '']">
        @forelse($logs as $log)
        <tr class="hover:bg-slate-50 text-sm">
            <td class="px-4 py-3 tabular-nums text-slate-500 whitespace-nowrap">
                {{ optional($log->timestamp)->format('d M Y H:i:s') ?? '—' }}
            </td>
            <td class="px-4 py-3">
                <div class="font-medium text-slate-800">{{ $log->actor_name ?? 'System' }}</div>
                @if($log->actor_role)
                <div class="text-xs text-slate-400 capitalize">{{ str_replace('_', ' ', $log->actor_role) }}</div>
                @endif
            </td>
            <td class="px-4 py-3">
                @php
                    $isAlert = str_contains((string) $log->action, 'blocked')
                        || str_contains((string) $log->action, 'rejected')
                        || str_contains((string) $log->action, 'deleted')
                        || str_contains((string) $log->action, 'cancelled')
                        || str_contains((string) $log->action, 'expired');
                @endphp
                <span class="inline-flex items-center px-2 py-0.5 rounded font-mono text-xs {{ $isAlert ? 'bg-red-50 text-red-700 border border-red-200' : 'bg-slate-100 text-slate-700 border border-slate-200' }}">
                    {{ $log->action }}
                </span>
            </td>
            <td class="px-4 py-3 whitespace-nowrap">
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-fleet-50 text-fleet-700">
                    {{ $log->entity }}
                </span>
                @if($log->entity_id)
                <span class="block text-[11px] font-mono text-slate-400 mt-0.5">#{{ substr((string) $log->entity_id, 0, 10) }}</span>
                @endif
            </td>
            <td class="px-4 py-3 text-slate-600 max-w-xs truncate" title="{{ $log->summary }}">
                {{ $log->summary ?? '—' }}
            </td>
            <td class="px-4 py-3 text-slate-400 font-mono text-xs whitespace-nowrap">{{ $log->ip_address ?? '—' }}</td>
            <td class="px-4 py-3 text-right whitespace-nowrap">
                <a href="{{ route('audit-logs.show', $log) }}" class="text-xs text-fleet-600 hover:underline font-medium">Details</a>
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="7" class="px-4 py-10 text-center text-slate-400 text-sm">No audit records found.</td>
        </tr>
        @endforelse
    </x-data-table>

    <div>{{ $logs->links() }}</div>
</div>
@endsection
