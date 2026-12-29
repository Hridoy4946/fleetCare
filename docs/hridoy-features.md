# Hridoy — FleetCare Features 1, 2, 15, 19, and 20

Documentation for Features **1, 2, 15, 19, and 20** implemented on `feature/hridoy` and merged into `staging`.

## Implemented Scope

| Feature | Summary |
|---|---|
| **1 — Fleet Vehicle Lifecycle & Registration Management** | Vehicle CRUD (`/vehicles`), unique `plate_number` / `engine_number` / `chassis_number` registration, lifecycle state machine (`Active` ↔ `In Maintenance` ↔ `Retired`) via `PATCH /vehicles/{vehicle}/state` with timestamped audit history, and dispatch blocking for non-active or expired-registration vehicles. |
| **2 — Driver License & Compliance Document Vault** | Driver profiles (`/drivers`), license/medical/training expiry tracking, secure compliance document vault (`NID`, `License`, `Medical`, `Training`) with upload, download, and deletion (`/drivers/{driver}/documents`), and automatic dispatch blocking for expired or missing compliance records. |
| **15 — Insurance Policy & Expiry Notification Pipeline** | Dedicated `InsurancePolicy` model & CRUD (`/insurance`), policy renewal workflow (`/insurance/{policy}/renew`) that marks the prior policy `Renewed` and syncs `vehicle.insurance_expiry`, 30 / 15 / 7 / 1-day alert thresholds with deduplicated `notified_windows`, `fleet:check-insurance-expiry` Artisan command (supports `--dry-run`), and `DispatchService` blocking when a vehicle's insurance policy is expired. |
| **19 — Bulk Asset & Fleet Data Import Processor** | CSV bulk import UI & endpoint (`/imports`, `GET /imports/template`) for `vehicles` and `drivers` via `BulkFleetImportService`, BOM-safe UTF-8 parsing, case-insensitive header normalization, per-row validation, within-file and database duplicate rejection, dry-run mode, structured per-row error reporting, and audit logging. |
| **20 — System Audit Trail & Administrative Activity Logging** | Standardized `AuditLogger` service (backward-compatible with `AuditLog::record()`), actor snapshot (`actor_id`, `actor_name`, `actor_role`), IP/user-agent metadata, `before`/`after` field diffs (`computeDiff`), searchable/filterable index (`/audit-logs`), diff inspection view (`/audit-logs/{auditLog}`), filtered CSV/JSON compliance export (`/audit-logs/export`), and immutable read-only enforcement (no `update`/`destroy` routes). |

## Key Files

### Controllers
- `backend/app/Http/Controllers/VehicleController.php`
- `backend/app/Http/Controllers/DriverController.php`
- `backend/app/Http/Controllers/DriverDocumentController.php`
- `backend/app/Http/Controllers/InsurancePolicyController.php`
- `backend/app/Http/Controllers/ImportController.php`
- `backend/app/Http/Controllers/AuditLogController.php`

### Models & Services
- `backend/app/Models/Vehicle.php`, `backend/app/Models/Driver.php`, `backend/app/Models/DriverDocument.php`
- `backend/app/Models/InsurancePolicy.php`, `backend/app/Models/AuditLog.php`
- `backend/app/Services/InsuranceExpiryService.php`
- `backend/app/Services/BulkFleetImportService.php`
- `backend/app/Services/AuditLogger.php`
- `backend/app/Console/Commands/CheckInsuranceExpiryCommand.php`

### Views & Migrations
- `frontend/views/vehicles/`
- `frontend/views/drivers/`
- `frontend/views/insurance/`
- `frontend/views/imports/index.blade.php`
- `frontend/views/audit_logs/index.blade.php`, `frontend/views/audit_logs/show.blade.php`
- `backend/database/migrations/2026_11_29_000001_create_insurance_policy_indexes.php`

## Role-Based Access Control (RBAC)

- **Vehicles, Drivers, Insurance writes, Bulk Import:** Protected by `fleet.operations` middleware (`fleet_manager`, `maintenance_staff`, `manager`, `admin`). `finance`, `driver`, and `internal_client` accounts receive `403` on mutations.
- **Audit Logs (`/audit-logs`, `/audit-logs/{auditLog}`, `/audit-logs/export`):** Restricted to `super_admin` and `fleet_manager`; `driver`, `client`, `finance`, and unauthenticated requests are blocked with `403` / redirect.

## Artisan Commands

Check insurance policy expiry windows (safe dry-run first):

```powershell
php artisan fleet:check-insurance-expiry --dry-run
php artisan fleet:check-insurance-expiry
```

## Automated Test Coverage

All feature test scripts run against isolated `fleetcare_verify_*` MongoDB databases and clean up their temporary collections on teardown:

```powershell
$env:Path = "C:\php84;" + $env:Path
php tests/fleet/insurance.php   # 35 checks
php tests/fleet/import.php      # 51 checks
php tests/fleet/audit.php       # 38 checks
php artisan view:cache
```
