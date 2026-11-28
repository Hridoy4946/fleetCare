@extends('layouts.app')

@section('title', 'Edit Policy')
@section('page-title', 'Edit ' . $policy->policy_type)

@section('content')
<div class="max-w-2xl">
    <form method="POST" action="{{ route('insurance.update', $policy) }}" class="space-y-5 bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        @csrf
        @method('PUT')

        @if($errors->any())
        <div class="rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-800">
            <ul class="list-disc list-inside space-y-1">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
        @endif

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

            <div class="sm:col-span-2 p-3 bg-slate-50 rounded-lg text-sm text-slate-600">
                <strong>Vehicle:</strong> {{ optional($policy->vehicle)->plate_number ?? $policy->vehicle_id }}
                &nbsp;|&nbsp;
                <strong>Type:</strong> {{ $policy->policy_type }}
                &nbsp;(cannot be changed — renew instead)
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Policy Number</label>
                <input type="text" name="policy_number" value="{{ old('policy_number', $policy->policy_number) }}"
                       class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 @error('policy_number') border-red-400 @enderror">
                @error('policy_number')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Provider</label>
                <input type="text" name="provider" value="{{ old('provider', $policy->provider) }}"
                       class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500">
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Status</label>
                <select name="status" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500">
                    @foreach($statuses as $status)
                        <option value="{{ $status }}" @selected(old('status', $policy->status) === $status)>{{ $status }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Issue Date</label>
                <input type="date" name="issue_date"
                       value="{{ old('issue_date', $policy->issue_date ? \Carbon\Carbon::parse($policy->issue_date)->format('Y-m-d') : '') }}"
                       class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500">
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Expiry Date <span class="text-red-500">*</span></label>
                <input type="date" name="expiry_date" required
                       value="{{ old('expiry_date', $policy->expiry_date ? \Carbon\Carbon::parse($policy->expiry_date)->format('Y-m-d') : '') }}"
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
                <textarea name="notes" rows="3"
                          class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500">{{ old('notes', $policy->notes) }}</textarea>
            </div>
        </div>

        <div class="flex gap-3 pt-2">
            <button type="submit" class="px-5 py-2 bg-fleet-600 text-white rounded-lg text-sm font-semibold hover:bg-fleet-700 transition-colors">
                Update Policy
            </button>
            <a href="{{ route('insurance.show', $policy) }}"
               class="px-5 py-2 bg-slate-100 text-slate-700 rounded-lg text-sm font-medium hover:bg-slate-200 transition-colors">
                Cancel
            </a>
        </div>
    </form>
</div>
@endsection
