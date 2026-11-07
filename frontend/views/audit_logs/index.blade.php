@extends('layouts.app')

@section('title', 'Audit Trail')
@section('page-title', 'Security & Audit Trail')

@section('content')
<div class="space-y-5">
    <x-data-table :headers="['Timestamp', 'Actor', 'Action', 'Entity', 'IP Address']">
        @forelse($logs as $log)
        <tr class="hover:bg-slate-50 text-sm">
            <td class="px-4 py-3 text-slate-500">{{ \Carbon\Carbon::parse($log->timestamp)->format('d M Y H:i:s') }}</td>
            <td class="px-4 py-3 font-medium">{{ $log->actor_name ?? 'System' }}</td>
            <td class="px-4 py-3 font-mono text-xs">{{ $log->action }}</td>
            <td class="px-4 py-3">{{ $log->entity }} #{{ substr($log->entity_id ?? '', 0, 8) }}</td>
            <td class="px-4 py-3 text-slate-400 font-mono text-xs">{{ $log->ip_address }}</td>
        </tr>
        @empty
        <tr>
            <td colspan="5" class="px-4 py-8 text-center text-slate-400">No audit log records recorded yet.</td>
        </tr>
        @endforelse
    </x-data-table>
</div>
@endsection

