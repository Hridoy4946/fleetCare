<?php
namespace App\Services;

use App\Models\AuditLog;
use App\Models\ClientBooking;
use App\Models\Trip;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Feature 6: booking transitions and transactional dispatch integration. */
class ClientBookingService
{
    public function __construct(private readonly DispatchService $dispatchService) {}

    public static function canReview(string $status): bool
    {
        return in_array($status, [ClientBooking::STATUS_PENDING, ClientBooking::STATUS_APPROVED], true);
    }

    public static function canAssign(string $status): bool
    {
        return $status === ClientBooking::STATUS_APPROVED;
    }

    public static function canClientCancel(string $status): bool
    {
        return $status === ClientBooking::STATUS_PENDING;
    }

    public function addEvent(ClientBooking $booking, string $event, ?string $detail = null): void
    {
        $history = $booking->status_history ?? [];
        $history[] = [
            'event' => $event,
            'detail' => $detail,
            'at' => now()->toIso8601String(),
            'actor_id' => (string) (auth()->id() ?? ''),
        ];
        $booking->status_history = $history;
    }

    /** A departure is valid only inside the requested inclusive time window. */
    public static function withinRequestedWindow(Carbon $departure, Carbon $start, Carbon $end): bool
    {
        return $departure->betweenIncluded($start, $end);
    }

    /**
     * Links an approved booking and new trip atomically.
     * MongoDB transactions require a replica set or sharded cluster.
     */
    public function dispatchApprovedBooking(ClientBooking $booking, array $data): Trip
    {
        return DB::connection('mongodb')->transaction(function () use ($booking, $data) {
            $current = ClientBooking::find($booking->getKey());
            if (! $current || ! self::canAssign((string)$current->status) || $current->trip_id) {
                throw new RuntimeException('Booking is not available for assignment.');
            }

            $departure = Carbon::parse($data['scheduled_time']);
            if (! self::withinRequestedWindow($departure, $current->requested_start, $current->requested_end)) {
                throw new RuntimeException('Departure must be inside the requested time window.');
            }

            // Never trust posted route or purpose when dispatching a client request.
            $data['route_details']['origin'] = $current->pickup_location;
            $data['route_details']['destination'] = $current->dropoff_location;
            $data['purpose'] = $current->purpose;
            $data['client_booking_id'] = (string)$current->getKey();

            $claimed = ClientBooking::where('_id', $current->getKey())
                ->where('status', ClientBooking::STATUS_APPROVED)
                ->whereNull('trip_id')
                ->update(['status' => ClientBooking::STATUS_ASSIGNED]);
            if ($claimed !== 1) {
                throw new RuntimeException('Booking has already changed or been assigned.');
            }

            $trip = $this->dispatchService->dispatch(
                (string)$data['vehicle_id'],
                (string)$data['driver_id'],
                $data
            );

            $current->refresh();
            $current->trip_id = (string)$trip->getKey();
            $this->addEvent($current, 'Scheduled', 'Vehicle and driver assigned');
            $current->save();

            AuditLog::record(
                'booking.assigned', 'ClientBooking', (string)$current->getKey(),
                ['status' => ClientBooking::STATUS_APPROVED],
                ['status' => $current->status, 'trip_id' => $current->trip_id]
            );
            return $trip;
        });
    }

    /** Recorded event history is optional to display; live trip status remains authoritative. */
    public function recordTripProgress(Trip $trip): void
    {
        if (! $trip->client_booking_id) return;
        $booking = ClientBooking::where('trip_id', (string)$trip->getKey())
            ->where('status', ClientBooking::STATUS_ASSIGNED)->first();
        if (! $booking) return;

        $stage = $booking->trackingStatus($trip);
        $history = $booking->status_history ?? [];
        $lastEvent = count($history) ? ($history[count($history) - 1]['event'] ?? null) : null;
        if ($lastEvent === $stage) return;

        $this->addEvent($booking, $stage);
        $booking->save();
    }
}
