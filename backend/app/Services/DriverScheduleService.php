<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\DriverShift;
use App\Models\Trip;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DriverScheduleService
{
    /** Serialize all scheduling writes for a driver, including Trip dispatch. */
    public function lockDriver(string $driverId): bool
    {
        return Driver::whereKey($driverId)->increment('dispatch_revision') === 1;
    }

    /** @return list<string> */
    public function conflicts(string $driverId, Carbon $start, Carbon $end, bool $assigningTrip, ?string $ignoreTripId = null): array
    {
        $issues = [];
        $shift = DriverShift::where('driver_id', $driverId)
            ->whereNull('cancelled_at')
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->orderBy('starts_at')
            ->first();

        if ($shift) {
            $issues[] = "Driver has a {$shift->type} period from {$shift->starts_at->format('d M H:i')} to {$shift->ends_at->format('d M H:i')}.";
        }

        $rest = $assigningTrip ? max(0, (int) config('fleetcare.minimum_driver_rest_minutes')) : 0;
        $earliest = $start->copy()->subMinutes($rest);
        $latest = $end->copy()->addMinutes($rest);

        $trips = Trip::where('driver_id', $driverId)
            ->whereIn('status', [Trip::STATUS_SCHEDULED, Trip::STATUS_IN_PROGRESS, Trip::STATUS_COMPLETED])
            ->when($ignoreTripId !== null, fn ($query) => $query->where('_id', '!=', $ignoreTripId))
            ->where(function ($query) use ($earliest) {
                $query->where('actual_end_time', '>', $earliest)
                    ->orWhere('scheduled_end_time', '>', $earliest)
                    ->orWhere('scheduled_time', '>=', $earliest)
                    ->orWhere('actual_start_time', '>=', $earliest)
                    ->orWhere('status', Trip::STATUS_IN_PROGRESS);
            })
            ->get();

        foreach ($trips as $trip) {
            $tripStart = $trip->actual_start_time ?? $trip->scheduled_time;
            if (! $tripStart) {
                continue;
            }

            $tripEnd = $trip->actual_end_time ?? $trip->scheduled_end_time ?? $tripStart;
            if ($trip->status === Trip::STATUS_IN_PROGRESS && $tripEnd->isPast()) {
                $tripEnd = now();
            }

            $label = 'trip #'.substr((string) $trip->getKey(), -7);
            if ($tripStart->lt($end) && ($tripEnd->gt($start) || $tripStart->gte($start))) {
                $issues[] = "Driver is already assigned to {$label} during this time.";
                break;
            }

            if ($rest > 0 && $tripStart->lt($latest) && $tripEnd->gt($earliest)) {
                $issues[] = "Driver needs at least {$rest} minutes of rest between this assignment and {$label}.";
                break;
            }
        }

        return $issues;
    }

    public function schedule(array $data): DriverShift
    {
        return DB::connection('mongodb')->transaction(function () use ($data): DriverShift {
            $driverId = $data['driver_id'];
            if (! $this->lockDriver($driverId) || Driver::find($driverId)?->status !== Driver::STATUS_ACTIVE) {
                throw new DomainException('Choose an active driver.');
            }

            $issues = $this->conflicts($driverId, Carbon::parse($data['starts_at']), Carbon::parse($data['ends_at']), false);
            if ($issues) {
                throw new DomainException(implode(' ', $issues));
            }

            $shift = DriverShift::create($data + ['scheduled_by' => (string) auth()->id()]);
            AuditLog::record('driver_shift.scheduled', 'DriverShift', (string) $shift->getKey(), null, $shift->toArray());

            return $shift;
        }, attempts: 3);
    }

    public function recordAttendance(DriverShift $shift, string $action): void
    {
        DB::connection('mongodb')->transaction(function () use ($shift, $action): void {
            $this->lockDriver($shift->driver_id);
            $current = DriverShift::findOrFail($shift->getKey());
            $now = now();

            if ($current->cancelled_at || $current->type !== DriverShift::DUTY) {
                throw new DomainException('Attendance is available for active duty shifts only.');
            }

            if ($action === 'check_in') {
                if ($current->checked_in_at || $now->lt($current->starts_at) || $now->gte($current->ends_at)) {
                    throw new DomainException('Check-in is available during the scheduled duty window.');
                }
                if (Trip::where('driver_id', $current->driver_id)->where('status', Trip::STATUS_IN_PROGRESS)->exists()) {
                    throw new DomainException('Complete the active trip before checking in to this duty.');
                }
                if (DriverShift::where('driver_id', $current->driver_id)->whereNotNull('checked_in_at')->whereNull('checked_out_at')->exists()) {
                    throw new DomainException('Check out of the previous duty before checking in again.');
                }
                $changes = ['checked_in_at' => $now];
            } else {
                if (! $current->checked_in_at || $current->checked_out_at) {
                    throw new DomainException('The driver must be checked in to this duty.');
                }
                if ($now->lt($current->ends_at)) {
                    throw new DomainException(
                        'You cannot check out before your duty ends at '
                        .$current->ends_at->format('g:i A').'.'
                    );
                }

                $changes = [
                    'checked_out_at' => $now,
                    'overtime_minutes' => $now->gt($current->ends_at)
                        ? (int) $current->ends_at->diffInMinutes($now)
                        : 0,
                ];
            }

            $before = $current->only(array_keys($changes));
            $current->update($changes);
            AuditLog::record('driver_shift.'.$action, 'DriverShift', (string) $current->getKey(), $before, $changes);
        }, attempts: 3);
    }

    public function cancel(DriverShift $shift): void
    {
        DB::connection('mongodb')->transaction(function () use ($shift): void {
            $this->lockDriver($shift->driver_id);
            $current = DriverShift::findOrFail($shift->getKey());
            if ($current->cancelled_at || $current->starts_at->lte(now())) {
                throw new DomainException('Only future, uncancelled shifts can be cancelled.');
            }

            $current->update(['cancelled_at' => now()]);
            AuditLog::record('driver_shift.cancelled', 'DriverShift', (string) $current->getKey(), null, ['cancelled_at' => $current->cancelled_at]);
        }, attempts: 3);
    }
}
