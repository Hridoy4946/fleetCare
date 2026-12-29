# FleetCare — Enterprise Vehicle Fleet Management & Telematics Portal

> **CSE Final Project | Software Engineering**
> Framework: Laravel 11.x · MongoDB · Tailwind CSS · Alpine.js

---

## 👥 Group Members

| Student ID | Name |
|------------|------|
| 21201316 | MD. MONIRUZZAMAN HRIDOY |
| 23301525 | Sanjida Afrin Mithila |
| 23301518 | Projukti Sinha |
| 24301577 | Motiur Rahman Mim |

---

## 📋 Project Information

| Field | Details |
|-------|---------|
| **Section** | 9 |
| **Section Faculty** | Sadif Ahmed [SADA] |
| **GitHub Repository** | https://github.com/Hridoy4946/fleetCare |
| **Tech Stack** | PHP 8.2+, Laravel 11.x, MongoDB (mongodb/laravel-mongodb), Tailwind CSS, Laravel Blade, Chart.js, DomPDF (barryvdh/laravel-dompdf), Excel Import (maatwebsite/excel) |

---

## 📊 Class Diagram

The system class diagram below shows the domain model, entity relationships, and key attributes:

[FleetCare Class Diagram](docs/assets/FleetCare_ClassDiagram_G6-1.pdf)

---

## 📁 Repository Structure

```
fleetCare/
├── app/
│   ├── Http/
│   │   └── Controllers/
│   │       ├── Auth/
│   │       │   └── AuthController.php          # Login / Logout
│   │       ├── VehicleController.php           # Full CRUD + lifecycle
│   │       ├── DriverController.php            # Full CRUD
│   │       ├── TripController.php              # Dispatch + status updates
│   │       ├── MaintenanceController.php       # Work order lifecycle
│   │       ├── FuelLogController.php           # Fuel refill records
│   │       ├── AnalyticsController.php         # Reports & dashboard
│   │       └── AuditLogController.php          # Read-only audit trail
│   ├── Models/
│   │   ├── User.php                            # Authenticatable user
│   │   ├── Vehicle.php                         # Fleet vehicle
│   │   ├── Driver.php                          # Driver profile
│   │   ├── Trip.php                            # Trip / journey record
│   │   ├── WorkOrder.php                       # Maintenance work order
│   │   ├── FuelLog.php                         # Fuel refilling record
│   │   └── AuditLog.php                        # Immutable audit trail
│   └── Services/
│       ├── DispatchService.php                 # Dispatch eligibility rules
│       ├── MaintenanceThresholdService.php     # Service interval checks
│       ├── InsuranceExpiryService.php          # Expiry monitoring
│       └── FuelEfficiencyService.php           # km/L & cost/km calculations
│
├── config/
│   └── database.php                            # MongoDB connection config
│
├── database/
│   ├── migrations/
│   │   └── 2024_01_01_000001_create_fleetcare_mongodb_indexes.php
│   └── seeders/
│       └── DatabaseSeeder.php                  # All seeders in one file
│
├── resources/views/
│   ├── layouts/
│   │   └── app.blade.php                       # Main sidebar layout (Tailwind)
│   ├── components/
│   │   ├── nav-link.blade.php                  # Sidebar navigation link
│   │   ├── stat-card.blade.php                 # KPI stat card
│   │   ├── status-badge.blade.php              # Coloured status pill
│   │   └── data-table.blade.php                # Reusable table wrapper
│   ├── auth/
│   │   └── login.blade.php
│   ├── vehicles/
│   │   ├── index.blade.php
│   │   ├── create.blade.php
│   │   └── show.blade.php
│   ├── drivers/                                # (stubs — implement per design)
│   ├── trips/
│   │   ├── index.blade.php
│   │   └── dispatch.blade.php
│   ├── maintenance/
│   │   └── index.blade.php
│   ├── analytics/
│   │   ├── dashboard.blade.php
│   │   └── cost_per_km.blade.php
│   └── audit_logs/
│       └── index.blade.php
│
└── routes/
    ├── web.php                                 # All Blade UI routes (20 named endpoints)
    ├── api.php                                 # Telematics + internal JSON APIs
    └── console.php                             # Scheduled background alert jobs
```

---

## ⚙️ Tech Stack

| Layer       | Technology                                   |
|-------------|----------------------------------------------|
| Framework   | Laravel 11.x                                 |
| Language    | PHP 8.2+                                     |
| Database    | MongoDB 7.x via `mongodb/laravel-mongodb ^4` |
| Frontend    | Blade + Tailwind CSS CDN + Alpine.js         |
| Auth        | Laravel built-in session auth                |
| Scheduling  | Laravel Scheduler (`php artisan schedule:run`) |

---

## 🚀 Installation & Setup

### 1. Prerequisites
- PHP 8.2+
- Composer
- MongoDB 6/7 running locally (port 27017)
- `php_mongodb` extension enabled in `php.ini`

### 2. Clone & install
```bash
git clone <repo-url> fleetCare
cd fleetCare
composer install
```

### 3. Environment
```bash
cp .env.example .env
php artisan key:generate
```

Edit `.env` and set your MongoDB credentials:
```dotenv
DB_CONNECTION=mongodb
DB_HOST=127.0.0.1
DB_PORT=27017
DB_DATABASE=fleetcare
```

### 4. Run migrations (creates MongoDB indexes)
```bash
php artisan migrate
```

### 5. Seed demo data
```bash
php artisan db:seed
```

Demo credentials after seeding:

| Email | Password | Role |
|---|---|---|
| `admin@fleetcare.app` | `password` | Super Admin |
| `fleet.manager@fleetcare.app` | `password` | Fleet Manager |
| `finance@fleetcare.app` | `password` | Finance |
| `maintenance@fleetcare.app` | `password` | Maintenance Staff |
| `driver1@fleetcare.app` | `password` | Driver |
| `driver2@fleetcare.app` | `password` | Driver |

### 6. Serve the application
```bash
php artisan serve
```

Visit: **http://localhost:8000**

### 7. Enable scheduled alerts
Add to system cron (Linux):
```bash
* * * * * cd /path/to/fleetCare && php artisan schedule:run >> /dev/null 2>&1
```

---

## 🏗️ Domain Architecture

```
Controller  →  Service  →  Model  →  MongoDB
     ↓
  Blade View  (presentational only)
```

**Core Business Services:**

| Service | Responsibility |
|---|---|
| `DispatchService` | Validates 11 dispatch eligibility rules (plus shift/rest conflicts) before creating a Trip |
| `MaintenanceThresholdService` | Checks odometer thresholds, advances service intervals |
| `InsuranceExpiryService` | Monitors vehicle insurance + driver license / medical expiry |
| `FuelEfficiencyService` | Calculates km/L and cost/km per vehicle and fleet-wide |

---

## 👥 Team Work Distribution

| Member | Module(s) |
|---|---|
| **Member A** | Vehicle CRUD, Work Orders, Maintenance lifecycle |
| **Member B** | Driver CRUD, Auth, User management |
| **Member C** | Trip Dispatch, Telematics API, Fuel Logs |
| **Member D** | Analytics reports, Dashboard, Audit Logs |

> Each domain has its own controller, service(s), model, and view folder for clean parallel development.

---

## 📊 Class Diagram

The system class diagram below shows the domain model, entity relationships, and key attributes:

[FleetCare Class Diagram](docs/assets/FleetCare_ClassDiagram_G6-1.pdf)

---

## 📋 Named Routes Reference

| Name | Method | URI | Description |
|---|---|---|---|
| `dashboard` | GET | `/dashboard` | Analytics dashboard |
| `vehicles.index` | GET | `/vehicles` | Vehicle list |
| `vehicles.create` | GET | `/vehicles/create` | Add vehicle form |
| `vehicles.store` | POST | `/vehicles` | Save vehicle |
| `vehicles.show` | GET | `/vehicles/{v}` | Vehicle detail |
| `vehicles.edit` | GET | `/vehicles/{v}/edit` | Edit form |
| `vehicles.update` | PUT | `/vehicles/{v}` | Update vehicle |
| `vehicles.destroy` | DELETE | `/vehicles/{v}` | Retire vehicle |
| `drivers.index` | GET | `/drivers` | Driver list |
| `drivers.*` | * | `/drivers/…` | Full CRUD |
| `trips.dispatch` | GET | `/trips/dispatch` | Dispatch form |
| `trips.store-dispatch` | POST | `/trips/dispatch` | Execute dispatch |
| `trips.index` | GET | `/trips` | Trip history |
| `trips.update-status` | PATCH | `/trips/{t}/status` | Update trip status |
| `trips.cancel` | PATCH | `/trips/{t}/cancel` | Cancel trip |
| `maintenance.index` | GET | `/maintenance` | Work order list |
| `maintenance.approve` | PATCH | `/maintenance/{wo}/approve` | Approve WO |
| `maintenance.complete` | PATCH | `/maintenance/{wo}/complete` | Complete WO |
| `fuel-logs.index` | GET | `/fuel-logs` | Fuel log list |
| `analytics.cost-per-km` | GET | `/analytics/cost-per-km` | Cost/km report |
| `analytics.expiry-alerts` | GET | `/analytics/expiry-alerts` | Expiry dashboard |
| `audit-logs.index` | GET | `/audit-logs` | Audit trail |

