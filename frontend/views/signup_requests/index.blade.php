@extends('layouts.app')
@section('title', 'Sign-up Requests')
@section('page-title', 'Sign-up Requests')

@section('content')
<div class="space-y-6">
    @error('signup')
    <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm">{{ $message }}</div>
    @enderror

    <div class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 overflow-x-auto">
        <div class="px-4 py-3 border-b border-slate-100 font-bold text-slate-800">Waiting for approval ({{ $pending->count() }})</div>
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                <tr><th class="px-4 py-2">Applicant</th><th class="px-4 py-2">Requested role</th><th class="px-4 py-2">Decision</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-slate-700">
                @forelse($pending as $item)
                <tr>
                    <td class="px-4 py-3">
                        <div class="font-semibold">{{ $item->name }}</div>
                        <div class="text-xs text-slate-500 break-all">{{ $item->email }}</div>
                        <div class="text-xs text-slate-400">{{ $item->created_at?->format('d M Y H:i') }}</div>
                    </td>
                    <td class="px-4 py-3">
                        <div class="font-semibold">{{ $item->roleLabel() }}</div>
                        @if($item->role === 'driver' && $item->license_number)
                        <div class="text-xs text-slate-500">Licence {{ $item->license_number }} ({{ $item->license_class }}), valid to {{ $item->license_expiry?->format('d M Y') }}</div>
                        <div class="text-xs text-slate-500">Medical valid to {{ $item->medical_clearance_expiry?->format('d M Y') }}</div>
                        <div class="text-xs text-slate-500">NID {{ $item->NID }} · {{ $item->contact_phone }}</div>
                        @else
                        <div class="text-xs text-slate-500">{{ $item->department }}</div>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex flex-col items-start gap-2">
                            <form method="POST" action="{{ route('signup-requests.approve', $item) }}">
                                @csrf @method('PATCH')
                                <button class="px-3 py-1.5 text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg">Approve</button>
                            </form>
                            <form method="POST" action="{{ route('signup-requests.reject', $item) }}" class="flex items-center gap-2">
                                @csrf @method('PATCH')
                                <input name="rejection_reason" maxlength="300" placeholder="Reason (optional)" class="border border-slate-300 rounded-lg px-2 py-1 text-xs bg-white text-slate-900" />
                                <button class="px-3 py-1.5 text-xs font-bold bg-red-600 hover:bg-red-700 text-white rounded-lg">Reject</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="3" class="px-4 py-6 text-center text-slate-500">No pending requests.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 overflow-x-auto">
        <div class="px-4 py-3 border-b border-slate-100 font-bold text-slate-800">Recently reviewed</div>
        <table class="min-w-full text-sm">
            <tbody class="divide-y divide-slate-100 text-slate-700">
                @forelse($reviewed as $item)
                <tr>
                    <td class="px-4 py-2">{{ $item->email }}</td>
                    <td class="px-4 py-2">{{ $item->roleLabel() }}</td>
                    <td class="px-4 py-2 font-semibold {{ $item->status === 'Approved' ? 'text-emerald-700' : 'text-red-600' }}">{{ $item->status }}</td>
                    <td class="px-4 py-2">{{ $item->rejection_reason }}</td>
                    <td class="px-4 py-2">{{ $item->reviewed_at?->format('d M Y H:i') }}</td>
                </tr>
                @empty
                <tr><td class="px-4 py-6 text-center text-slate-500">Nothing reviewed yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
