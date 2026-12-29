# Staging aligned with main's structure (all 11 features)

## Why this change was needed

PR #3 merged Projukti's features into `staging` using a standard Laravel layout
(`app/`, `resources/views/`). That merge dropped the team's `backend/` +
`frontend/` structure from `main`, and with it Hridoy's Feature 1 and
Feature 2 code. Staging then had only older template versions of the vehicle
and driver files.

## Layout (same as main)

| Purpose | Folder |
| - | - |
| Controllers, models, services, middleware | `backend/app/` |
| Configuration | `backend/config/` (`view.php` points at `frontend/views`) |
| Migrations and seeders | `backend/database/` |
| Web, API and console routes | `backend/routes/` |
| Application bootstrap | `backend/bootstrap/app.php` |
| Blade views | `frontend/views/` |
| CSS / JS (Vite, Tailwind) | `frontend/css`, `frontend/js` |
| Root bridges for tooling | `artisan`, `bootstrap/app.php`, `public/index.php` |

`composer.json` autoloads `App\` from `backend/app/`. Main also contained
stale duplicate copies in a root `app/` and `resources/views/`; those
duplicates are not kept, so every class and view has exactly one location.

## Features in this branch

| # | Feature | Owner |
| - | - | - |
| 1 | Vehicle Lifecycle & Registration | Hridoy |
| 2 | Driver License & Compliance Document Vault | Hridoy |
| 3 | Vendor Directory & Performance Scoring | Projukti |
| 5 | Trip Dispatch & Route Assignment | Sanjida |
| 6 | Client Booking & Tracking Portal | Sanjida |
| 7 | Fuel Ledger & Anomaly Detection | Motiur |
| 8 | Toll & Parking Expense Allocation | Motiur |
| 9 | Spare Parts Inventory & Reorder Alerts | Projukti |
| 10 | Maintenance Work Order Workflow | Projukti |
| 11 | Maintenance Alert & Mileage Threshold Engine | Projukti |
| 12 | Tire Lifecycle & Tread Tracking | Projukti |

## What was combined in shared files

- **Vehicle model / VehicleController / vehicle views**: Hridoy's versions
  (vehicle types, departments, lifecycle history, `transitionTo`, the
  `vehicles.state` route, unique engine/chassis numbers), plus the
  Feature 11 service-schedule fields, overdue markers and threshold banner.
  The schedule inputs live in `frontend/views/vehicles/partials/service-schedule.blade.php`.
- **Driver model / DriverController / driver views / DriverDocument**:
  Hridoy's versions. `isEligible()` remains as an alias of
  `isEligibleForDispatch()`.
- **DispatchService**: Hridoy's vehicle and driver compliance checks and
  messages, plus maintenance-grace, open-repair and tire-replacement blocks.
- **routes/web.php**: staging routes plus `vehicles.state` and the three
  `drivers.documents.*` routes. **routes/api.php**: main's telematics routes
  and `Api/TelematicsController`.
- **DatabaseSeeder**: Hridoy's demo seeder (destructive; never run it on real data).
- **config/app.php**: main's (`FleetCare`, `Asia/Dhaka`).

## Verification (run from the project root)

```
php artisan route:list
php artisan view:cache
php tests/fleet/policy.php        # 15 checks
php tests/fleet/integration.php   # 36 checks, disposable database
```

A browser-style run also opened all 45 GET pages as the fleet manager and
exercised: vehicle registration with service schedule, lifecycle transition
(history + audit), vehicle edit, driver registration, document upload,
download and delete, dispatch blocked for expired license / In Maintenance
vehicle, and a valid dispatch.

Already missing in both main and staging before this change (not part of the 11 features):
the `analytics.department_costs` and `audit_logs.show` views.
