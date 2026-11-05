@extends('layouts.app')
@section('title', 'Audit Logs')
@section('page-title', 'Audit Log Trail')

@section('content')
<div class="space-y-5">
    {{-- Filter bar --}}
    <form method="GET" action="{{ route('audit-logs.index') }}"
          class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 px-5 py-4 flex flex-wrap items-end gap-4">
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Entity</label>
            <select name="entity" class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                <option value="">All</option>
                @foreach($entities as $e)
                <option value="{{ $e }}" {{ request('entity') === $e ? 'selected' : '' }}>{{ $e }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">From</label>
            <input type="date" name="from" value="{{ request('from') }}"
                   class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">To</label>
            <input type="date" name="to" value="{{ request('to') }}"
                   class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
        </div>
        <button type="submit" class="px-4 py-2 text-sm font-medium bg-fleet-600 text-white rounded-lg hover:bg-fleet-700 transition">
            Filter
        </button>
        <a href="{{ route('audit-logs.index') }}" class="text-sm text-slate-500 hover:text-slate-700">Reset</a>
    </form>

    <x-data-table :headers="['Timestamp', 'Actor', 'Role', 'Action', 'Entity', 'IP', '']">
        @forelse($logs as $log)
        <tr class="hover:bg-slate-50 text-sm">
            <td class="px-4 py-3 tabular-nums text-slate-500 whitespace-nowrap">
                {{ \Carbon\Carbon::parse($log->timestamp)->format('d M Y H:i:s') }}
            </td>
            <td class="px-4 py-3 font-medium text-slate-800">{{ $log->actor_name ?? '—' }}</td>
            <td class="px-4 py-3 text-slate-500 capitalize">{{ str_replace('_', ' ', $log->actor_role ?? '') }}</td>
            <td class="px-4 py-3 font-mono text-xs text-slate-700 bg-slate-50 rounded">{{ $log->action }}</td>
            <td class="px-4 py-3 text-slate-600">{{ $log->entity }} <span class="text-xs text-slate-400">#{{ substr($log->entity_id ?? '', 0, 8) }}</span></td>
            <td class="px-4 py-3 text-slate-400 font-mono text-xs">{{ $log->ip_address }}</td>
            <td class="px-4 py-3">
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

