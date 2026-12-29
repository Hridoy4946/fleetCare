@extends('layouts.app')

@section('title', 'Driver Shifts & Attendance')
@section('page-title', 'Driver Shifts & Attendance')

@section('content')
<div class="space-y-5">
    <p class="text-sm text-slate-600">Times are shown in {{ config('app.timezone') }}. Current time <span data-shift-clock>{{ now()->format('d M Y, H:i:s') }}</span>.</p>
    @if($isManager)
    <p class="text-sm text-slate-600">The assigned driver records check-in and checkout from their own account.</p>
    @endif
    @if($isManager)
    <section class="rounded-xl bg-white p-5 ring-1 ring-slate-200">
        <h2 class="mb-4 text-base font-semibold text-slate-900">Schedule duty or rest</h2>
        <form method="POST" action="{{ route('driver-shifts.store') }}" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @csrf
            <label class="text-sm font-medium text-slate-700">Driver
                <select name="driver_id" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Select driver</option>
                    @foreach($drivers as $driver)
                    <option value="{{ $driver->getKey() }}" @selected(old('driver_id') == $driver->getKey())>{{ $driver->full_name ?: $driver->employee_id }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm font-medium text-slate-700">Type
                <select name="type" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="Duty" @selected(old('type') === 'Duty')>Duty</option>
                    <option value="Rest" @selected(old('type') === 'Rest')>Rest</option>
                </select>
            </label>
            <label class="text-sm font-medium text-slate-700">Starts
                <input type="datetime-local" name="starts_at" value="{{ old('starts_at') }}" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="text-sm font-medium text-slate-700">Ends
                <input type="datetime-local" name="ends_at" value="{{ old('ends_at') }}" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="text-sm font-medium text-slate-700 sm:col-span-2 xl:col-span-3">Notes
                <input type="text" name="notes" maxlength="500" value="{{ old('notes') }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </label>
            <div class="flex flex-col justify-end gap-1">
                <span class="text-xs text-slate-500">{{ config('app.timezone') }}</span>
                <button class="rounded-lg bg-fleet-700 px-4 py-2 text-sm font-semibold text-white hover:bg-fleet-800">Save schedule</button>
            </div>
        </form>
    </section>

    <form method="GET" action="{{ route('driver-shifts.index') }}" class="flex flex-wrap items-end gap-3">
        <label class="text-sm font-medium text-slate-700">Filter by driver
            <select name="driver" class="mt-1 block rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">All drivers</option>
                @foreach($drivers as $driver)
                <option value="{{ $driver->getKey() }}" @selected(request('driver') == $driver->getKey())>{{ $driver->full_name ?: $driver->employee_id }}</option>
                @endforeach
            </select>
        </label>
        <button class="rounded-lg bg-white px-3 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-300">Filter</button>
    </form>
    @endif

    <x-data-table :headers="['Driver', 'Type', 'Scheduled window', 'Attendance', 'Overtime', 'Actions']">
        @forelse($shifts as $shift)
        @php
            $now = now();
            $openDuty = $shift->type === 'Duty'
                && !$shift->cancelled_at
                && $shift->checked_out_at === null;
            $isCheckedIn = $openDuty && $shift->checked_in_at !== null;
            $awaitingCheckIn = $openDuty && $shift->checked_in_at === null;
            $canCheckIn = $awaitingCheckIn && $shift->starts_at->lte($now) && $shift->ends_at->gt($now);
            $nextChange = null;
            if (!$isManager && $awaitingCheckIn && $shift->ends_at->gt($now)) {
                $nextChange = $shift->starts_at->gt($now) ? $shift->starts_at->timestamp : $shift->ends_at->timestamp;
            }
        @endphp
        <tr class="text-sm hover:bg-slate-50" data-attendance-refresh-at="{{ $nextChange }}">
            <td class="px-4 py-3 font-medium">{{ $shift->driver?->full_name ?: ($shift->driver?->employee_id ?? 'Unknown driver') }}</td>
            <td class="px-4 py-3">{{ $shift->type }}</td>
            <td class="px-4 py-3">
                {{ $shift->starts_at->format('d M Y, H:i') }}<br>
                {{ $shift->ends_at->format('d M Y, H:i') }}
                @if($shift->notes)<p class="mt-1 text-xs text-slate-500">{{ $shift->notes }}</p>@endif
            </td>
            <td class="px-4 py-3">
                <span class="font-medium">{{ $shift->attendance_status }}</span>
                @if($shift->checked_in_at)
                    <p class="text-xs text-slate-500">In &middot; {{ $shift->checked_in_at->format('d M, H:i') }}</p>
                @endif
                @if($shift->checked_out_at)
                    <p class="text-xs text-slate-500">Out &middot; {{ $shift->checked_out_at->format('d M, H:i') }}</p>
                @endif
            </td>
            <td class="px-4 py-3">
                @if($isCheckedIn)
                    <span data-live-overtime="{{ $shift->ends_at->timestamp }}">{{ $shift->ends_at->lte($now) ? (int) $shift->ends_at->diffInMinutes($now).' min so far' : '—' }}</span>
                @elseif($shift->overtime_minutes === null)
                    &mdash;
                @else
                    {{ $shift->overtime_minutes }} min
                @endif
            </td>
            <td class="px-4 py-3">
                @if(
                    !$isManager
                    && $shift->type === 'Duty'
                    && !$shift->cancelled_at
                    && $shift->checked_out_at === null
                    && (
                        $shift->checked_in_at !== null
                        || (
                            $shift->starts_at->lte(now())
                            && $shift->ends_at->gt(now())
                        )
                    )
                )
                <form method="POST" action="{{ route('driver-shifts.attendance', $shift) }}">
                    @csrf @method('PATCH')
                    <button name="action" value="{{ $shift->checked_in_at ? 'check_out' : 'check_in' }}" class="font-semibold text-fleet-700 hover:underline">
                        {{ $shift->checked_in_at ? 'Check out' : 'Check in' }}
                    </button>
                </form>
                @elseif(!$isManager && $awaitingCheckIn && $shift->starts_at->gt($now))
                <button type="button" disabled class="font-semibold text-slate-400 cursor-not-allowed">Check in</button>
                <p class="mt-1 text-xs text-slate-500">Opens {{ $shift->starts_at->format('d M, H:i') }}</p>
                @elseif(!$isManager && $awaitingCheckIn && $shift->ends_at->lte($now))
                <span class="text-xs text-slate-500">Check-in window ended</span>
                @endif

                @if($isManager && !$shift->cancelled_at && $shift->starts_at->gt(now()))
                <form method="POST" action="{{ route('driver-shifts.cancel', $shift) }}">
                    @csrf @method('PATCH')
                    <button class="text-red-700 hover:underline">Cancel</button>
                </form>
                @endif
            </td>
        </tr>
        @empty
        <tr><td colspan="6" class="p-8 text-center text-sm text-slate-500">No shifts found.</td></tr>
        @endforelse
    </x-data-table>
    {{ $shifts->links() }}
</div>
@endsection

@push('scripts')
<script>
(() => {
    const cells = document.querySelectorAll('[data-live-overtime]');
    const boundaries = document.querySelectorAll('[data-attendance-refresh-at]:not([data-attendance-refresh-at=""])');
    const clock = document.querySelector('[data-shift-clock]');
    const formatter = new Intl.DateTimeFormat('en-GB', {
        timeZone: @json(config('app.timezone')),
        day: '2-digit', month: 'short', year: 'numeric',
        hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23'
    });

    const clockOffset = {{ now()->getTimestampMs() }} - Date.now();
    let refreshing = false;

    function updateAttendance() {
        const now = Date.now() + clockOffset;
        if (clock) clock.textContent = formatter.format(now);

        for (const cell of cells) {
            const end = Number(cell.dataset.liveOvertime) * 1000;
            cell.textContent = now < end
                ? '\u2014'
                : Math.floor((now - end) / 60000) + ' min so far';
        }

        if (!refreshing && Array.from(boundaries).some(row => now >= Number(row.dataset.attendanceRefreshAt) * 1000)) {
            refreshing = true;
            window.location.reload();
        }
    }

    updateAttendance();
    window.setInterval(updateAttendance, 1000);
})();
</script>
@endpush
