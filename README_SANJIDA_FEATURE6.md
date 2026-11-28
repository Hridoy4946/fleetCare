# FleetCare — Feature 6 (Sanjida Afrin Mithila, 23301525)

**Client Delivery Booking & Tracking Portal** — Laravel 11 + MongoDB + Blade.

This implementation is based on the previously updated FleetCare ZIP. Projukti's Feature 3/9/10/11/12 code is retained as the existing baseline and is not reimplemented here. For a clean merge, use the separate **Feature6_ChangesOnly.zip**.

## What Feature 6 does

1. An authenticated `internal_client` (also supports `client`) submits a request with pickup, drop-off, load size, departure time window, purpose, and optional passenger count/contact/instructions.
2. The request is stored in MongoDB `client_bookings` with server-assigned `client_id`, `Pending` status, and an event timeline.
3. Only a Fleet Manager can review the complete queue, approve a Pending request, or reject Pending/Approved with a reason.
4. An Approved request can be dispatched from its detail page. Existing vehicle/driver compliance checks run via `DispatchService`, and the new Trip is linked to the request inside a MongoDB transaction.
5. Clients see **Scheduled → In Transit → Delivered** or **Failed**, derived live from `Trip.status` (`Scheduled`, `In Progress`, `Completed`, `Cancelled`).
6. Clients can view only their own requests and cancel only Pending ones. Client accounts cannot open fleet, trip, analytics, driver, or admin URLs.
7. Booking approval, rejection, cancellation, and trip assignment are written to the existing audit log.

## Quick start

Prerequisites: PHP 8.2+, Composer, PHP MongoDB extension, MongoDB replica set or Atlas cluster (required for atomic booking dispatch).

```bash
cd fleetCare-main
composer install
cp .env.example .env             # On Windows: copy .env.example .env
php artisan key:generate
```

Set `.env` MongoDB connection values, e.g. `MONGODB_URI=mongodb://127.0.0.1:27017/?replicaSet=rs0`, `DB_CONNECTION=mongodb`, `DB_DATABASE=fleetcare`. Configure the MongoDB replica set to match your installation. For local development **do not** run a destructive seeder against real records.

```bash
php artisan migrate
php artisan db:seed --class=ClientBookingDemoSeeder
php artisan serve
```

The new seeder is **non-destructive** and may be run more than once. It creates one demo client and two Pending bookings.

Demo client (local development only): `client.demo@fleetcare.app` / `DemoClient!2026`. Replace this password before shared testing/deployment. The existing main `DatabaseSeeder` includes a Fleet Manager (`fleet.manager@fleetcare.app` / `password`) **only if your team has run its initial demo seed**. Do not rerun the main seeder on an existing database: it truncates multiple collections. If you do not have a manager account, create one via an admin-approved user creation workflow or Tinker with role `fleet_manager`.

## URLs and permissions

| URL / action | Internal Client | Fleet Manager | Other roles |
|---|---|---|---|
| `GET /bookings` | Own requests | All requests / review queue | Forbidden |
| `GET /bookings/create`, `POST /bookings` | Yes | No | Forbidden |
| `GET /bookings/{booking}` | Own only | All | Forbidden |
| `PATCH /bookings/{booking}/approve` | No | Pending only | Forbidden |
| `PATCH /bookings/{booking}/reject` | No | Pending or Approved | Forbidden |
| `PATCH /bookings/{booking}/cancel` | Own Pending only | No | Forbidden |
| `GET /trips/dispatch?booking_id=...` | No | Approved only | Forbidden |

Other FleetCare roles retain their existing non-client permissions except that only Fleet Managers can create/cancel trip dispatches. The administrator has read-only trip access but cannot approve bookings or dispatch.

## Demo workflow

1. Sign in as the demo client. Open **My Transport Bookings** and create a request with a future departure window.
2. Sign out, then sign in as a Fleet Manager. Open **Client Booking Queue**.
3. Review the request, then click **Approve**.
4. Click **Assign vehicle & driver**, choose an eligible vehicle and driver, and dispatch inside the client's time window.
5. Open the trip from the booking detail. Change `Scheduled` to `In Progress`, then `Completed`.
6. Return to the client account and refresh the booking detail: labels become `Scheduled`, `In Transit`, and `Delivered`.
7. In a separate test, cancel a Scheduled trip as the Fleet Manager and verify the client's tracking label becomes `Failed`.
8. Verify another client cannot open the first client's booking URL (HTTP 403).

## Files changed for Feature 6

- `backend/app/Models/ClientBooking.php`, `backend/app/Models/User.php`, `backend/app/Models/Trip.php`
- `backend/app/Services/ClientBookingService.php`
- `backend/app/Http/Controllers/ClientBookingController.php`, `backend/app/Http/Controllers/TripController.php`, `backend/app/Http/Controllers/Auth/AuthController.php`
- `backend/app/Http/Middleware/RestrictClientPortal.php`, `backend/bootstrap/app.php`
- `backend/routes/web.php`
- `frontend/views/bookings/*.blade.php`, `frontend/views/trips/dispatch.blade.php`, `frontend/views/trips/show.blade.php`, `frontend/views/layouts/app.blade.php`
- `backend/database/migrations/2026_11_07_000003_create_client_booking_indexes.php`
- `backend/database/seeders/ClientBookingDemoSeeder.php`
- `tests/Unit/ClientBookingRulesTest.php`, `tests/Feature/ClientBookingPortalTest.php`, `phpunit.xml`

## Tests and limitations

```bash
php artisan test --testsuite='FleetCare Unit'
# Optional MongoDB integration tests, only with a disposable database:
FLEETCARE_RUN_MONGO_TESTS=1 php artisan test --testsuite='FleetCare Feature (requires test MongoDB)'
```

`phpunit.xml` sets `DB_DATABASE=fleetcare_test`; integration tests additionally refuse to run if that name differs. Never point test credentials at production data.

**Validation performed during implementation:** all PHP files passed `php -l`. Full Laravel boot, HTTP routes, MongoDB transactions, Blade rendering, and integration tests could **not** be executed here because the local runtime lacks installed Composer dependencies, PHP MongoDB extension, and MongoDB service. These must be verified on your development machine. This is a completed implementation for local integration testing, not a claim of production readiness.

**Note on tracking:** This feature tracks *trip status*, not live GPS coordinates. Telematics is Feature 4 and is intentionally not implemented here. `ClientBooking` stores its own review and tracking timeline; the current progress label always comes from the linked Trip, including if a status was updated outside this controller.
