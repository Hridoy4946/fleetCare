<?php
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClientBooking;
use App\Models\User;
use App\Services\ClientBookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Feature 6 — Client Delivery Booking & Tracking Portal. */
class ClientBookingController extends Controller
{
    public function __construct(private readonly ClientBookingService $bookingService) {}

    private function isClient(): bool
    {
        return in_array(auth()->user()?->role, [User::ROLE_INTERNAL_CLIENT, User::ROLE_CLIENT], true);
    }

    private function isManager(): bool
    {
        return (bool) auth()->user()?->managesFleet();
    }

    private function authorizePortal(): void
    {
        abort_unless($this->isClient() || $this->isManager(), 403);
    }

    private function authorizeOwnerOrManager(ClientBooking $booking): void
    {
        abort_unless($this->isManager() || ($this->isClient() && (string)$booking->client_id === (string)auth()->id()), 403);
    }

    public function index(Request $request): View
    {
        $this->authorizePortal();
        $status = $request->validate(['status' => ['nullable', Rule::in(ClientBooking::STATUSES)]])['status'] ?? null;
        $query = ClientBooking::query();
        if ($this->isClient()) $query->ownedBy((string)auth()->id());
        if ($status) $query->where('status', $status);
        return view('bookings.index', [
            'bookings' => $query->orderByDesc('created_at')->paginate(15)->withQueryString(),
            'isManager' => $this->isManager(),
            'statusFilter' => $status,
        ]);
    }

    public function create(): View
    {
        abort_unless($this->isClient() || auth()->user()?->role === User::ROLE_SUPER_ADMIN, 403);
        return view('bookings.create');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->isClient() || auth()->user()?->role === User::ROLE_SUPER_ADMIN, 403);
        $validated = $request->validate([
            'pickup_location' => 'required|string|max:200|different:dropoff_location',
            'dropoff_location' => 'required|string|max:200',
            'load_size' => 'required|string|max:120',
            'passenger_count' => 'nullable|integer|min:0|max:100',
            'requested_start' => 'required|date|after:now',
            'requested_end' => 'required|date|after:requested_start',
            'purpose' => 'required|string|max:300',
            'special_instructions' => 'nullable|string|max:1000',
            'contact_phone' => 'nullable|string|max:30',
        ]);
        $booking = ClientBooking::create($validated + [
            'client_id' => (string)auth()->id(),
            'department' => auth()->user()->department,
            'status' => ClientBooking::STATUS_PENDING,
            'trip_id' => null,
            'status_history' => [[
                'event' => 'Requested', 'detail' => 'Transport request submitted',
                'at' => now()->toIso8601String(), 'actor_id' => (string)auth()->id(),
            ]],
        ]);
        AuditLog::record('booking.created', 'ClientBooking', (string)$booking->getKey(), null, $booking->toArray());
        return redirect()->route('bookings.show', $booking)->with('success', 'Request submitted for Fleet Manager review.');
    }

    public function show(ClientBooking $booking): View
    {
        $this->authorizeOwnerOrManager($booking);
        $trip = $booking->trip_id ? $booking->trip : null;
        if ($trip) $trip->load(['vehicle', 'driver.user']);
        return view('bookings.show', [
            'booking' => $booking,
            'trip' => $trip,
            'trackingStatus' => $booking->trackingStatus($trip),
            'isManager' => $this->isManager(),
            'isClient' => $this->isClient(),
        ]);
    }

    public function approve(ClientBooking $booking): RedirectResponse
    {
        abort_unless($this->isManager(), 403);
        if ($booking->status !== ClientBooking::STATUS_PENDING) {
            return back()->withErrors(['status' => 'Only pending requests can be approved.']);
        }
        if ($booking->requested_end->isPast()) {
            return back()->withErrors(['status' => 'The requested time window has expired.']);
        }
        $updated = ClientBooking::where('_id', $booking->getKey())
            ->where('status', ClientBooking::STATUS_PENDING)
            ->update(['status' => ClientBooking::STATUS_APPROVED, 'reviewed_at' => now(), 'reviewed_by' => (string)auth()->id()]);
        if ($updated !== 1) return back()->withErrors(['status' => 'Request changed while under review.']);
        $booking->refresh();
        $this->bookingService->addEvent($booking, 'Approved');
        $booking->save();
        AuditLog::record('booking.approved', 'ClientBooking', (string)$booking->getKey(), ['status' => 'Pending'], ['status' => 'Approved']);
        return back()->with('success', 'Request approved. You may now assign a trip.');
    }

    public function reject(Request $request, ClientBooking $booking): RedirectResponse
    {
        abort_unless($this->isManager(), 403);
        $validated = $request->validate(['rejection_reason' => 'required|string|max:500']);
        if (! ClientBookingService::canReview((string)$booking->status)) {
            return back()->withErrors(['status' => 'Only pending or approved requests may be rejected.']);
        }
        $prior = $booking->status;
        $updated = ClientBooking::where('_id', $booking->getKey())
            ->whereIn('status', [ClientBooking::STATUS_PENDING, ClientBooking::STATUS_APPROVED])
            ->update([
                'status' => ClientBooking::STATUS_REJECTED,
                'reviewed_at' => now(),
                'reviewed_by' => (string)auth()->id(),
                'rejection_reason' => $validated['rejection_reason'],
            ]);
        if ($updated !== 1) return back()->withErrors(['status' => 'Request changed while under review.']);
        $booking->refresh();
        $this->bookingService->addEvent($booking, 'Rejected', $booking->rejection_reason);
        $booking->save();
        AuditLog::record('booking.rejected', 'ClientBooking', (string)$booking->getKey(), ['status' => $prior], ['status' => 'Rejected']);
        return back()->with('success', 'Request rejected.');
    }

    public function cancel(ClientBooking $booking): RedirectResponse
    {
        abort_unless($this->isClient() && (string)$booking->client_id === (string)auth()->id(), 403);
        if (! ClientBookingService::canClientCancel((string)$booking->status)) {
            return back()->withErrors(['status' => 'Only pending requests can be cancelled.']);
        }
        $updated = ClientBooking::where('_id', $booking->getKey())
            ->where('status', ClientBooking::STATUS_PENDING)
            ->update(['status' => ClientBooking::STATUS_CANCELLED]);
        if ($updated !== 1) return back()->withErrors(['status' => 'Request can no longer be cancelled.']);
        $booking->refresh();
        $this->bookingService->addEvent($booking, 'Cancelled', 'Cancelled by client before review');
        $booking->save();
        AuditLog::record('booking.cancelled', 'ClientBooking', (string)$booking->getKey(), ['status' => 'Pending'], ['status' => 'Cancelled']);
        return back()->with('success', 'Request cancelled.');
    }
}
