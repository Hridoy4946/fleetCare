@extends('layouts.app')

@section('title', 'Renew Policy')
@section('page-title', 'Renew ' . $policy->policy_type . ' — ' . optional($policy->vehicle)->plate_number)

@section('content')
<div class="max-w-2xl space-y-5">

    {{-- Current policy summary --}}
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-sm text-amber-800">
        <p class="font-semibold mb-1">Renewing existing policy</p>
        <p>
            <strong>{{ $policy->policy_number ?? '(no number)' }}</strong>
            &nbsp;·&nbsp; Expires: {{ $policy->expiry_date ? \Carbon\Carbon::parse($policy->expiry_date)->format('d M Y') : '—' }}
            &nbsp;·&nbsp; Status: {{ $policy->computed_status }}
        </p>
        <p class="mt-1 text-xs text-amber-700">
            Submitting this form creates a new <em>Active</em> policy and marks the current policy as <em>Renewed</em>.
        </p>
    </div>

    <form method="POST" action="{{ route('insurance.renew', $policy) }}"
          class="space-y-5 bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        @csrf

        @if($errors->any())
        <div class="rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-800">
            <ul class="list-disc list-inside space-y-1">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
        @endif

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">New Policy Number</label>
                <input type="text" name="policy_number" value="{{ old('policy_number') }}" placeholder="e.g. POL-2025-001"
                       class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500">
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Provider</label>
                <input type="text" name="provider" value="{{ old('provider', $policy->provider) }}"
                       class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500">
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Issue Date <span class="text-red-500">*</span></label>
                <input type="date" name="issue_date" value="{{ old('issue_date', now()->format('Y-m-d')) }}" required
                       class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 @error('issue_date') border-red-400 @enderror">
                @error('issue_date')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">New Expiry Date <span class="text-red-500">*</span></label>
                <input type="date" name="expiry_date" value="{{ old('expiry_date') }}" required
                       class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 @error('expiry_date') border-red-400 @enderror">
                @error('expiry_date')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Coverage Amount (৳)</label>
                <input type="number" name="coverage_amount" step="0.01" min="0"
                       value="{{ old('coverage_amount', $policy->coverage_amount) }}"
                       class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500">
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Premium / Fee (৳)</label>
                <input type="number" name="premium_amount" step="0.01" min="0"
                       value="{{ old('premium_amount', $policy->premium_amount) }}"
                       class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500">
            </div>

            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700 mb-1">Notes</label>
                <textarea name="notes" rows="2"
                          class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500"
                          placeholder="Optional remarks about this renewal…">{{ old('notes') }}</textarea>
            </div>
        </div>

        <div class="flex gap-3 pt-2">
            <button type="submit"
                    class="px-5 py-2 bg-fleet-600 text-white rounded-lg text-sm font-semibold hover:bg-fleet-700 transition-colors">
                Confirm Renewal
            </button>
            <a href="{{ route('insurance.show', $policy) }}"
               class="px-5 py-2 bg-slate-100 text-slate-700 rounded-lg text-sm font-medium hover:bg-slate-200 transition-colors">
                Cancel
            </a>
        </div>
    </form>
</div>
@endsection
