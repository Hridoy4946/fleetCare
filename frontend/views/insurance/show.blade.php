@extends('layouts.app')

@section('title', 'Policy Details')
@section('page-title', $policy->policy_type . ' — ' . (optional($policy->vehicle)->plate_number ?? 'Unknown Vehicle'))

@section('content')
<div class="space-y-6 max-w-3xl">

    @if(session('success'))
    <div class="rounded-lg bg-green-50 border border-green-200 px-4 py-3 text-sm text-green-800">
        {{ session('success') }}
    </div>
    @endif

    {{-- Policy Card --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 space-y-4">
        <div class="flex items-start justify-between">
            <div>
                <h2 class="text-lg font-bold text-slate-800">{{ $policy->policy_type }}</h2>
                <p class="text-sm text-slate-500">{{ optional($policy->vehicle)->plate_number ?? 'Unknown Vehicle' }}</p>
            </div>
            <div class="flex items-center gap-2">
                <x-status-badge :value="$policy->computed_status" />
                @if(in_array(auth()->user()?->role, ['fleet_manager','maintenance_staff','manager','admin','super_admin'], true))
                <a href="{{ route('insurance.edit', $policy) }}"
                   class="px-3 py-1 text-xs bg-slate-100 text-slate-700 rounded-lg hover:bg-slate-200">Edit</a>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4 text-sm">
            <div>
                <p class="text-xs text-slate-500 uppercase tracking-wide font-medium mb-0.5">Policy Number</p>
                <p class="font-mono font-semibold">{{ $policy->policy_number ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-slate-500 uppercase tracking-wide font-medium mb-0.5">Provider</p>
                <p>{{ $policy->provider ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-slate-500 uppercase tracking-wide font-medium mb-0.5">Issue Date</p>
                <p>{{ $policy->issue_date ? \Carbon\Carbon::parse($policy->issue_date)->format('d M Y') : '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-slate-500 uppercase tracking-wide font-medium mb-0.5">Expiry Date</p>
                <p>{{ $policy->expiry_date ? \Carbon\Carbon::parse($policy->expiry_date)->format('d M Y') : '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-slate-500 uppercase tracking-wide font-medium mb-0.5">Coverage Amount</p>
                <p>{{ $policy->coverage_amount ? '৳ ' . number_format($policy->coverage_amount, 2) : '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-slate-500 uppercase tracking-wide font-medium mb-0.5">Premium / Fee</p>
                <p>{{ $policy->premium_amount ? '৳ ' . number_format($policy->premium_amount, 2) : '—' }}</p>
            </div>
        </div>

        {{-- Expiry countdown --}}
        @php $days = $policy->daysUntilExpiry(); @endphp
        @if($days !== null)
        <div class="rounded-lg px-4 py-3
            @if($days < 0) bg-red-50 border border-red-200 text-red-800
            @elseif($days <= 7) bg-red-50 border border-red-200 text-red-800
            @elseif($days <= 30) bg-amber-50 border border-amber-200 text-amber-800
            @else bg-green-50 border border-green-200 text-green-800 @endif">
            @if($days < 0)
                ⚠ Expired {{ abs($days) }} day(s) ago
            @elseif($days === 0)
                ⚠ Expires today
            @else
                {{ $days }} day(s) until expiry
            @endif
        </div>
        @endif

        @if($policy->notes)
        <div>
            <p class="text-xs text-slate-500 uppercase tracking-wide font-medium mb-0.5">Notes</p>
            <p class="text-sm text-slate-700">{{ $policy->notes }}</p>
        </div>
        @endif

        {{-- Action buttons --}}
        @if(in_array(auth()->user()?->role, ['fleet_manager','maintenance_staff','manager','admin','super_admin'], true))
        <div class="flex gap-3 pt-2 border-t border-slate-100">
            <a href="{{ route('insurance.renew.form', $policy) }}"
               class="px-4 py-2 bg-fleet-600 text-white text-sm rounded-lg font-semibold hover:bg-fleet-700 transition-colors">
                Renew Policy
            </a>
            <a href="{{ route('insurance.edit', $policy) }}"
               class="px-4 py-2 bg-slate-100 text-slate-700 text-sm rounded-lg font-medium hover:bg-slate-200 transition-colors">
                Edit
            </a>
            <form method="POST" action="{{ route('insurance.destroy', $policy) }}"
                  onsubmit="return confirm('Delete this policy? This action cannot be undone.')">
                @csrf
                @method('DELETE')
                <button type="submit"
                        class="px-4 py-2 bg-red-50 text-red-700 text-sm rounded-lg font-medium hover:bg-red-100 transition-colors border border-red-200">
                    Delete
                </button>
            </form>
        </div>
        @endif
    </div>

    {{-- Renewal history --}}
    @if($history->isNotEmpty())
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <h3 class="text-sm font-semibold text-slate-700 mb-3">Renewal History</h3>
        <div class="space-y-2">
            @foreach($history as $renewal)
            <div class="flex items-center justify-between text-sm border border-slate-100 rounded-lg px-4 py-2">
                <span class="font-mono text-xs">{{ $renewal->policy_number ?? '(no number)' }}</span>
                <span>{{ $renewal->expiry_date ? \Carbon\Carbon::parse($renewal->expiry_date)->format('d M Y') : '—' }}</span>
                <x-status-badge :value="$renewal->computed_status" />
                <a href="{{ route('insurance.show', $renewal) }}" class="text-fleet-600 text-xs hover:underline">View</a>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    <div>
        <a href="{{ route('insurance.index') }}" class="text-sm text-fleet-600 hover:underline">← Back to Insurance Policies</a>
    </div>

</div>
@endsection
