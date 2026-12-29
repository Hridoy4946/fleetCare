<?php

namespace App\Services;

use App\Models\ClientBooking;
use App\Models\Driver;
use App\Models\Incident;
use App\Models\InsurancePolicy;
use App\Models\SparePart;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;

class NotificationBellService
{
    /**
     * Build all live in-app notifications scoped to the authenticated user's role,
     * each tagged with a deterministic key and fingerprint.
     *
     * @return list<array{key: string, fingerprint: string, title: string, subtitle: string, url: string, level: string}>
     */
    public function rawForUser(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $items = [];

        try {
            $role = $user->role;

            // Internal clients: show updates on their own bookings
            if (in_array($role, [User::ROLE_INTERNAL_CLIENT, User::ROLE_CLIENT], true)) {
                $bookings = ClientBooking::where('client_id', (string) $user->getKey())
                    ->whereIn('status', [ClientBooking::STATUS_PENDING, ClientBooking::STATUS_APPROVED, ClientBooking::STATUS_ASSIGNED])
                    ->orderByDesc('updated_at')
                    ->limit(5)
                    ->get();

                foreach ($bookings as $b) {
                    $key = 'active_booking_' . $b->getKey();
                    $items[] = [
                        'key'         => $key,
                        'fingerprint' => $key . ':' . $b->status . ':' . ($b->updated_at?->timestamp ?? 0),
                        'title'       => "Booking: {$b->status}",
                        'subtitle'    => "{$b->pickup_location} → {$b->dropoff_location}",
                        'url'         => route('bookings.show', $b),
                        'level'       => 'info',
                    ];
                }

                return $items;
            }

            // Drivers: show own assigned trips & expiring documents
            if ($role === User::ROLE_DRIVER) {
                $driver = $user->driverProfile;
                if ($driver) {
                    if ($driver->license_expiry && Carbon::parse($driver->license_expiry)->lte(now()->addDays(30))) {
                        $days = (int) now()->startOfDay()->diffInDays(Carbon::parse($driver->license_expiry)->startOfDay(), false);
                        $state = $days < 0 ? 'expired' : 'soon';
                        $items[] = [
                            'key'         => 'driver_license_expiry',
                            'fingerprint' => 'driver_license_expiry:' . $state . ':' . Carbon::parse($driver->license_expiry)->format('Y-m-d'),
                            'title'       => $days < 0 ? 'Driving License Expired' : 'Driving License Expiring Soon',
                            'subtitle'    => $days < 0 ? 'Expired ' . abs($days) . 'd ago' : "Expires in {$days} day(s)",
                            'url'         => route('profile.show'),
                            'level'       => $days <= 7 ? 'danger' : 'warning',
                        ];
                    }
                    $upcomingTrips = Trip::where('driver_id', (string) $driver->getKey())
                        ->whereIn('status', [Trip::STATUS_SCHEDULED, Trip::STATUS_IN_PROGRESS])
                        ->orderBy('scheduled_time')
                        ->limit(4)
                        ->get();
                    foreach ($upcomingTrips as $t) {
                        $key = 'upcoming_trip_' . $t->getKey();
                        $items[] = [
                            'key'         => $key,
                            'fingerprint' => $key . ':' . $t->status,
                            'title'       => "Trip {$t->status}",
                            'subtitle'    => ($t->route_details['origin'] ?? 'Origin') . ' → ' . ($t->route_details['destination'] ?? 'Destination'),
                            'url'         => route('trips.show', $t),
                            'level'       => 'info',
                        ];
                    }
                }

                return $items;
            }

            // Fleet managers, admins, staff, finance: operational alerts
            $soon = now()->addDays(30)->endOfDay();

            $overdueVehicles = Vehicle::where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)
                ->whereNotNull('next_service_date')
                ->where('next_service_date', '<', now()->startOfDay())
                ->count();
            if ($overdueVehicles > 0) {
                $items[] = [
                    'key'         => 'maintenance_overdue',
                    'fingerprint' => 'maintenance_overdue:' . $overdueVehicles,
                    'title'       => $overdueVehicles . ' ' . ($overdueVehicles === 1 ? 'vehicle' : 'vehicles') . ' overdue for maintenance',
                    'subtitle'    => 'Review maintenance schedule thresholds',
                    'url'         => route('maintenance-alerts.index'),
                    'level'       => 'danger',
                ];
            }

            $expiringPolicies = InsurancePolicy::where('status', 'Active')
                ->whereNotNull('expiry_date')
                ->where('expiry_date', '<=', $soon)
                ->count();
            if ($expiringPolicies > 0) {
                $items[] = [
                    'key'         => 'insurance_expiring',
                    'fingerprint' => 'insurance_expiring:' . $expiringPolicies,
                    'title'       => $expiringPolicies . ' insurance ' . ($expiringPolicies === 1 ? 'policy' : 'policies') . ' expiring or expired',
                    'subtitle'    => 'Within 30-day compliance window',
                    'url'         => route('insurance.index'),
                    'level'       => 'warning',
                ];
            }

            $expiringLicenses = Driver::where('status', 'Active')
                ->whereNotNull('license_expiry')
                ->where('license_expiry', '<=', $soon)
                ->count();
            if ($expiringLicenses > 0) {
                $items[] = [
                    'key'         => 'license_expiring',
                    'fingerprint' => 'license_expiring:' . $expiringLicenses,
                    'title'       => $expiringLicenses . ' ' . ($expiringLicenses === 1 ? 'driver license' : 'driver licenses') . ' expiring soon',
                    'subtitle'    => 'Check driver compliance vault',
                    'url'         => route('analytics.expiry-alerts'),
                    'level'       => 'warning',
                ];
            }

            $expiringMedical = Driver::where('status', 'Active')
                ->whereNotNull('medical_clearance_expiry')
                ->where('medical_clearance_expiry', '<=', $soon)
                ->count();
            if ($expiringMedical > 0) {
                $items[] = [
                    'key'         => 'medical_expiring',
                    'fingerprint' => 'medical_expiring:' . $expiringMedical,
                    'title'       => $expiringMedical . ' medical ' . ($expiringMedical === 1 ? 'clearance' : 'clearances') . ' expiring soon',
                    'subtitle'    => 'Required for active dispatch eligibility',
                    'url'         => route('analytics.expiry-alerts'),
                    'level'       => 'warning',
                ];
            }

            $lowStock = SparePart::where('is_active', true)->get()->filter(
                fn ($p) => (float) ($p->quantity_in_stock ?? 0) <= (float) ($p->reorder_level ?? 0)
            )->count();
            if ($lowStock > 0) {
                $items[] = [
                    'key'         => 'low_stock',
                    'fingerprint' => 'low_stock:' . $lowStock,
                    'title'       => $lowStock . ' spare ' . ($lowStock === 1 ? 'part' : 'parts') . ' at or below reorder level',
                    'subtitle'    => 'Restock recommended in inventory',
                    'url'         => route('inventory.reorder'),
                    'level'       => 'warning',
                ];
            }

            $pendingBookings = ClientBooking::where('status', ClientBooking::STATUS_PENDING)->count();
            if ($pendingBookings > 0) {
                $items[] = [
                    'key'         => 'pending_bookings',
                    'fingerprint' => 'pending_bookings:' . $pendingBookings,
                    'title'       => $pendingBookings . ' pending client ' . ($pendingBookings === 1 ? 'booking' : 'bookings'),
                    'subtitle'    => 'Awaiting manager approval',
                    'url'         => route('bookings.index'),
                    'level'       => 'info',
                ];
            }

            $openIncidents = Incident::where('status', Incident::STATUS_OPEN)->count();
            if ($openIncidents > 0) {
                $items[] = [
                    'key'         => 'open_incidents',
                    'fingerprint' => 'open_incidents:' . $openIncidents,
                    'title'       => $openIncidents . ' open ' . ($openIncidents === 1 ? 'incident' : 'incidents'),
                    'subtitle'    => 'Review reported accidents & breakdowns',
                    'url'         => route('fleet.incidents.index'),
                    'level'       => 'danger',
                ];
            }

            // Only alerts that lead to a page in this role's menu.
            $visible = match ($role) {
                'finance'           => ['insurance_expiring'],
                'maintenance_staff' => ['maintenance_overdue', 'insurance_expiring', 'license_expiring', 'medical_expiring', 'low_stock'],
                default             => null,
            };
            if ($visible !== null) {
                $items = array_values(array_filter($items, fn ($item) => in_array($item['key'], $visible, true)));
            }
        } catch (\Throwable $e) {
            // Never break page rendering if a transient DB read fails inside the layout
        }

        return $items;
    }

    /**
     * Return visible (non-dismissed) notification items for the user.
     *
     * @return list<array{key: string, fingerprint: string, title: string, subtitle: string, url: string, level: string}>
     */
    public function forUser(?User $user): array
    {
        return $this->stateForUser($user)['items'];
    }

    /**
     * Return filtered notification items, active count, and whether any alerts are currently dismissed.
     *
     * @return array{items: list<array{key: string, fingerprint: string, title: string, subtitle: string, url: string, level: string}>, count: int, has_dismissed: bool}
     */
    public function stateForUser(?User $user): array
    {
        $raw = $this->rawForUser($user);
        $dismissed = $this->dismissedMap($user);

        $visible = [];
        $hasDismissed = false;

        foreach ($raw as $item) {
            $key = $item['key'];
            if (isset($dismissed[$key]) && $dismissed[$key] === $item['fingerprint']) {
                $hasDismissed = true;
                continue;
            }
            $visible[] = $item;
        }

        return [
            'items'         => $visible,
            'count'         => count($visible),
            'has_dismissed' => $hasDismissed,
        ];
    }

    /**
     * Dismiss all currently active alerts for this user (by key => fingerprint).
     */
    public function dismissAll(User $user): void
    {
        $map = [];
        foreach ($this->rawForUser($user) as $item) {
            $map[$item['key']] = $item['fingerprint'];
        }

        $user->forceFill(['dismissed_notifications' => $map])->save();
    }

    /**
     * Restore all dismissed alerts for this user.
     */
    public function restoreAll(User $user): void
    {
        $user->forceFill(['dismissed_notifications' => []])->save();
    }

    /**
     * Safely normalize the user's dismissed_notifications map from MongoDB.
     *
     * @return array<string, string>
     */
    private function dismissedMap(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $raw = $user->dismissed_notifications ?? [];
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        } elseif ($raw instanceof \Traversable) {
            $raw = iterator_to_array($raw);
        }

        return is_array($raw) ? $raw : [];
    }
}
