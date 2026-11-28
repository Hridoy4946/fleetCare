# Projukti Sinha — FleetCare features 3, 9, 10, 11 and 12

This update extends the uploaded FleetCare source on `projukti-maintenance`. It keeps the existing Laravel 11 / MongoDB integration and local replica-set setup.

## Implemented scope

| Feature | Implementation |
|---|---|
| 3 — Vendor directory | Create/edit vendors, active status, search/type/status filters, work history, completion/timeliness/estimate-accuracy breakdown and weighted score. Completed and Closed jobs qualify; rejected jobs are excluded. |
| 9 — Inventory | Existing transactional receipts/issues and replay protection, complete paginated/filterable warehouse ledger, warehouse location/catalog settings, reorder alerts for all active parts at or below their threshold. |
| 10 — Work orders | Creation with total estimate, approval/rejection, vendor assignment, start/complete/close workflow, inventory consumption, closure cost posting and audit, concurrent open-order limit. Preventive closure advances mileage and date schedules. |
| 11 — Maintenance alerts | Per-vehicle mileage/date schedules, warnings at 90% of the interval, due alerts, configurable grace limits, live dispatch blocking, daily deduplicated alert snapshots. |
| 12 — Tire lifecycle | Serialized tires, installation, position rotation/swap, inspections, tread thresholds, removal/retirement/replacement workflow, full paginated event history, vehicle cost posting and dispatch blocking for installed tires requiring replacement. |

## Validation status

PHP syntax and embedded PHP expressions in Blade templates were checked in a PHP 8.4 WebAssembly runtime. The standalone maintenance policy boundary tests passed. These checks do **not** establish Laravel/MongoDB integration or rendered UI correctness.

`tests/fleet/integration.php` is supplied for your local replica set. It checks duplicate receipts/issues, changed-token rejection, whole-piece rules, insufficient stock, transaction rollback on a write error, open-order limits, duplicate closure/cost/audit prevention, mileage/date advancement, vendor score, tire installation/rotation/removal/retirement and alert deduplication. It has not been executed against your database from this environment.

The installer runs these checks locally and stops on failure. Consider the features ready for final acceptance only after that passes and you complete the browser walkthrough below. Simultaneous multi-process races are not covered by this smoke script.

## Operating rules

- Module routes require an active fleet_manager, manager or admin account. Drivers and super_admin accounts cannot perform these operational actions.
- Pending Approval → Approved → Assigned to Vendor → In Progress → Completed → Closed. A pending order can instead be Rejected. Parts may be issued while Approved or In Progress.
- At most two non-closed/non-rejected orders per vehicle by default. Creating an order locks the vehicle document inside a transaction to serialize the count check.
- Enter an **estimated total** including anticipated parts and labor. Labor cost is not the total estimate. Legacy orders without an estimate are excluded from estimate accuracy.
- Vendor completion score = finished / non-rejected assigned orders × 100. Timeliness starts at 100 and loses 10 per late day. Estimate accuracy = max(0,100 − absolute(actual−estimate)/estimate × 100). Zero estimate/zero actual scores 100; zero estimate/nonzero actual scores 0. Available components use normalized configured weights. One completed/closed job is required for a rating.
- A stock receipt records purchase price in the ledger. Issues use the current catalog unit cost, which is preserved on the movement and work order. This is not FIFO or weighted-average accounting.
- Tire assets are tracked separately from spare parts. Do not charge the same physical tire through both modules. Purchase cost is charged once to the first installation vehicle; later moves charge only entered service costs.
- Tread cannot increase on the same tire. Register a new asset for a replacement. Remove the old asset, retire it if appropriate, then install the replacement in the freed position. A rotation into an occupied position swaps both tires in one transaction.
- A tire at or below its configured tread threshold requires replacement. The default 1.6 mm is a configurable demonstration policy, not a universal legal or manufacturer specification.
- Maintenance warnings begin at last_service + 90% × (next_service − last_service), independently for mileage and dates. Dispatch blocks **after** the due threshold plus grace (500 km / 7 days by default); either limit can block. Configure appropriate values in `backend/config/maintenance.php`.
- New preventive closures set the date schedule. Existing closed orders are not silently rewritten: set missing dates in Maintenance Alerts.
- Closing an order does not automatically reactivate an In Maintenance vehicle. Review remaining work and use the existing vehicle lifecycle controls before dispatch. Retired vehicles cannot use the new maintenance/tire workflows.
- Cost/km uses period fuel expense + closed work-order posted costs + tire event posted costs. Receipts are not added again. With no trip distance, cost/km is unavailable.
- Alerts are in-app; no email/SMS provider is configured. Pages and dispatch use live checks. The scheduled command maintains deduplicated snapshots.

## Automatic alert refresh on Windows

From the project directory, keep a separate PowerShell terminal running:

```powershell
& 'C:\Users\proto\AppData\Local\Programs\PHP\8.5.12-1\nts\x64\php.exe' artisan schedule:work
```

It runs the alert command daily at 06:00 Asia/Dhaka while this process and MongoDB are running. For an unattended machine, configure Windows Task Scheduler to run the same PHP executable with arguments `artisan schedule:run`, starting in your project directory, every minute. Do not run both scheduler methods simultaneously.

Run once immediately:

```powershell
& 'C:\Users\proto\AppData\Local\Programs\PHP\8.5.12-1\nts\x64\php.exe' artisan fleet:maintenance-alert
```

The uploaded source scheduled two undefined commands (`fleet:expiry-alert`, `fleet:driver-expiry-alert`). Their schedules are commented out until the owning features supply those commands. Existing compliance services/pages are retained.

## Browser acceptance walkthrough

1. Sign in as the fleet manager. Open Vendors, filter by type/status, and open a vendor name to inspect its score/history.
2. Inventory: receive stock once, open Warehouse Ledger and confirm the before/after balance. Change the reorder threshold and check Reorder Alerts. Restore your intended threshold.
3. Create a new preventive order for a non-retired vehicle, enter a realistic total estimate, approve, assign an active vendor, and start repair.
4. Issue one part. Confirm stock drops once and cost increases by catalog unit cost. Finish with the current vehicle odometer and date, then close. Confirm one posted cost and next mileage/date on Maintenance Alerts.
5. On a test vehicle, set a due schedule beyond grace. Attempt dispatch and confirm the maintenance explanation. Restore the intended schedule.
6. Tires: register two test tires, install them in distinct positions, rotate one into the other's position, inspect at the configured tread threshold, and verify replacement/dispatch blocking. Remove and retire the worn tire; register/install its replacement. Inspect full event history and the cost report.
7. Test access with a driver account: operational module URLs must return 403.
8. Review Audit Trail and use date filters on Analytics → Cost Per KM.

Use dedicated demo records for the walkthrough. Do not run `migrate:fresh`, `db:wipe` or `db:seed`: the existing seeder can erase demo data.

## Test commands

```powershell
$phpExe = 'C:\Users\proto\AppData\Local\Programs\PHP\8.5.12-1\nts\x64\php.exe'
& $phpExe tests/fleet/policy.php
& $phpExe tests/fleet/integration.php
& $phpExe artisan view:cache
& $phpExe artisan route:list --name=maintenance
```

Integration verification uses a random `fleetcare_verify_<random>` database on the configured MongoDB server and deletes only that newly created database in a `finally` block. Your MongoDB user needs permission to create/drop that test database. If the process is forcibly killed, only a temporary verification database may remain. No app database is dropped or seeded.

## Scope and review notes

The package does not upgrade Composer dependencies, fix the earlier Composer security advisories, deploy the app or push Git commits. It adds one non-destructive index migration. Its rollback retains indexes and operational records. Review existing dependency advisories separately before public deployment.

The integration smoke checks are not a substitute for concurrent load testing, full authorization tests, or review against the complete course marking rubric. Only the five feature titles were available as the acceptance scope.
