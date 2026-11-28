> **Superseded:** the project now follows main's `backend/` + `frontend/` layout. See `docs/main-structure-merge.md`.

# Staging merge review

Prepared against Projukti commit `7f7e8a405e89a6fc8a5654d24df65c5b7804f4fe` and staging commit `700a382ca8117ff6613b7de50495d74c1fd9ed1a`.

This (superseded) merge used staging's standard Laravel folders (`app`, `config`, `routes`, `database`, `resources/views`) and its unchanged composer.json/composer.lock dependency pair: Laravel 13 and MongoDB Laravel 5.12. Dependencies must be installed again. The old backend/frontend duplicate sources are removed.

Preserved: client booking approval/dispatch links, client portal restrictions, trip role checks, fuel recording and anomaly detection, toll/parking expenses, trip operating-cost allocation, and teammate navigation. Projukti's transactional inventory and closure services, maintenance policy, vendor scoring, tire lifecycle and tests are moved into the shared structure. Dispatch checks maintenance grace, open repairs and installed tire replacement in addition to existing driver/trip/document rules. A repair cannot start while a scheduled or active trip exists.

Operational write access: fleet_manager, maintenance_staff, manager, admin. Finance and super_admin retain read access to these modules. Client accounts remain limited to the booking portal. Vehicle activation remains a separate lifecycle action; closing a work order does not automatically reactivate the vehicle.

The compatibility migration adds canonical field names to old staging records without removing their original fields. It preserves stock balances, tire serials, service dates, fuel logs and historical movement references. Completed staging orders identified by their original status history are marked as already cost-posted, preventing duplicate charges on closure. Existing tire history arrays remain stored. Equivalent indexes are reused rather than recreated under conflicting names. Do not run seeders or migrate:fresh against an existing database.

Validation completed here:
- PHP 8.4 parser: all source files and embedded Blade expressions passed.
- 15 maintenance boundary policy checks passed.
- 81 registered routes: every controller action and view route reference resolves; no duplicate route names.
- No merge markers or unresolved Git entries remain.

Required local validation:
- composer install using the locked staging dependencies and PHP 8.5/MongoDB extension.
- php artisan route:list and php artisan view:cache.
- php tests/fleet/integration.php: original 22 checks plus 14 merge checks, using a disposable randomly named database. Tests include legacy data conversion, index reuse, old closure cost replay, combined costing and role restrictions. These MongoDB checks could not be executed in the preparation environment.
- After tests pass, back up your development database, then run php artisan migrate. This applies additive data compatibility changes and indexes; do not point the walkthrough at the team's shared production database.
- Browser: log in as fleet_manager; check vendors, inventory receipt/ledger, maintenance creation through closure, maintenance alerts/dispatch block, tire registration/events and analytics.
- Teammate walkthrough: internal client creates a booking; manager approves/dispatches it; fuel and toll pages remain available at /fleet/fuel-logs and /fleet/toll-expenses. Check a trip's expense breakdown.

Do not push this prepared merge until local validation succeeds. If either remote branch has advanced, refresh this merge against the new heads first. No remote branch was changed during preparation.
