@extends('layouts.app')

@section('title', 'Audit Event Details')
@section('page-title', 'Audit Event #' . substr((string) $auditLog->getKey(), 0, 8))

@section('content')
<div class="space-y-6 max-w-5xl">

    <div class="flex items-center justify-between">
        <a href="{{ route('audit-logs.index') }}" class="text-sm text-fleet-600 hover:underline font-medium">
            ← Back to Audit Trail
        </a>
        <span class="text-xs font-mono text-slate-400">Immutable Record ID: {{ $auditLog->getKey() }}</span>
    </div>

    {{-- Metadata Card --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
            <div>
                <span class="inline-flex items-center px-2.5 py-1 rounded font-mono text-xs font-semibold bg-fleet-50 text-fleet-700 border border-fleet-200">
                    {{ $auditLog->action }}
                </span>
                <p class="text-sm text-slate-700 mt-2 font-medium">
                    {{ $auditLog->summary ?? ($auditLog->entity . ' event recorded') }}
                </p>
            </div>
            <div class="text-right text-xs text-slate-500">
                <p class="font-semibold text-slate-700">
                    {{ optional($auditLog->timestamp)->format('d M Y, H:i:s') ?? '—' }}
                </p>
                <p class="text-slate-400">{{ optional($auditLog->timestamp)->diffForHumans() ?? '' }}</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
            <div>
                <p class="text-xs text-slate-500 uppercase tracking-wide font-medium mb-0.5">Actor</p>
                <p class="font-semibold text-slate-800">{{ $auditLog->actor_name ?? 'System' }}</p>
                @if($auditLog->actor_id)
                <p class="text-xs font-mono text-slate-400">#{{ $auditLog->actor_id }}</p>
                @endif
            </div>
            <div>
                <p class="text-xs text-slate-500 uppercase tracking-wide font-medium mb-0.5">Actor Role</p>
                <p class="capitalize text-slate-700">{{ $auditLog->actor_role ? str_replace('_', ' ', $auditLog->actor_role) : '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-slate-500 uppercase tracking-wide font-medium mb-0.5">Target Entity</p>
                <p class="font-semibold text-slate-800">{{ $auditLog->entity ?? '—' }}</p>
                <p class="text-xs font-mono text-slate-500">{{ $auditLog->entity_id ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-slate-500 uppercase tracking-wide font-medium mb-0.5">Client / Source</p>
                <p class="font-mono text-xs text-slate-700">{{ $auditLog->ip_address ?? '—' }}</p>
                <p class="text-xs text-slate-400 truncate" title="{{ $auditLog->user_agent }}">{{ $auditLog->user_agent ?? '—' }}</p>
            </div>
        </div>
    </div>

    {{-- Structured Before vs. After Diff Table --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-sm font-semibold text-slate-800">Before vs. After State Comparison</h2>
            <span class="text-xs text-slate-500">{{ count($diffRows) }} field(s) inspected</span>
        </div>

        @if(! empty($diffRows))
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-600">
                    <tr>
                        <th class="px-4 py-2.5 text-left font-semibold w-48">Field</th>
                        <th class="px-4 py-2.5 text-left font-semibold">Before</th>
                        <th class="px-4 py-2.5 text-left font-semibold">After</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($diffRows as $row)
                    <tr class="{{ $row['changed'] ? 'bg-amber-50/40' : '' }}">
                        <td class="px-4 py-2.5 font-mono text-xs font-semibold text-slate-700 align-top">
                            {{ $row['field'] }}
                            @if($row['changed'])
                            <span class="ml-1 inline-block w-1.5 h-1.5 rounded-full bg-amber-500" title="Modified"></span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 font-mono text-xs text-red-700 align-top break-all">
                            @if($row['before'] === null)
                                <span class="text-slate-400 italic">null</span>
                            @elseif(is_bool($row['before']))
                                {{ $row['before'] ? 'true' : 'false' }}
                            @elseif(is_array($row['before']) || is_object($row['before']))
                                <pre class="whitespace-pre-wrap text-[11px] bg-red-50/60 p-2 rounded">{{ json_encode($row['before'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                            @else
                                {{ $row['before'] }}
                            @endif
                        </td>
                        <td class="px-4 py-2.5 font-mono text-xs text-green-800 align-top break-all">
                            @if($row['after'] === null)
                                <span class="text-slate-400 italic">null</span>
                            @elseif(is_bool($row['after']))
                                {{ $row['after'] ? 'true' : 'false' }}
                            @elseif(is_array($row['after']) || is_object($row['after']))
                                <pre class="whitespace-pre-wrap text-[11px] bg-green-50/60 p-2 rounded">{{ json_encode($row['after'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                            @else
                                {{ $row['after'] }}
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @else
        <div class="px-6 py-8 text-center text-sm text-slate-400">
            No structured state payload was recorded for this event.
        </div>
        @endif
    </div>

    {{-- Raw JSON Payload Fallback --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-4">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">Raw Before Snapshot</h3>
            <pre class="text-xs font-mono text-slate-700 bg-slate-50 rounded-lg p-3 overflow-x-auto max-h-64">{{ json_encode($auditLog->before, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-4">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">Raw After Snapshot</h3>
            <pre class="text-xs font-mono text-slate-700 bg-slate-50 rounded-lg p-3 overflow-x-auto max-h-64">{{ json_encode($auditLog->after, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
        </div>
    </div>

</div>
@endsection
