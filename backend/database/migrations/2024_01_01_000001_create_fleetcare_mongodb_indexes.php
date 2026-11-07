<?php

namespace Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use MongoDB\Laravel\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mongodb';

    public function up(): void
    {
        // 1. Vehicles
        Schema::connection('mongodb')->table('vehicles', function (Blueprint $collection) {
            $collection->unique('plate_number');
            $collection->unique('engine_number');
            $collection->unique('chassis_number');
            $collection->index('lifecycle_state');
            $collection->index('department');
            $collection->index('vehicle_type');
            $collection->index('insurance_expiry');
            $collection->index('registration_expiry');
            $collection->index('odometer_km');
        });

        // 2. Drivers
        Schema::connection('mongodb')->table('drivers', function (Blueprint $collection) {
            $collection->unique('NID');
            $collection->unique('license_number');
            $collection->unique('employee_id');
            $collection->index('user_id');
            $collection->index('status');
            $collection->index('license_expiry');
            $collection->index('medical_clearance_expiry');
        });

        // 3. Driver Compliance Document Vault
        Schema::connection('mongodb')->table('driver_documents', function (Blueprint $collection) {
            $collection->index('driver_id');
            $collection->index('document_type');
            $collection->index('expiry_date');
            $collection->index('status');
        });

        // 4. Trips
        Schema::connection('mongodb')->table('trips', function (Blueprint $collection) {
            $collection->index('vehicle_id');
            $collection->index('driver_id');
            $collection->index('status');
            $collection->index('scheduled_time');
        });

        // 5. Work Orders
        Schema::connection('mongodb')->table('work_orders', function (Blueprint $collection) {
            $collection->index('vehicle_id');
            $collection->index('status');
            $collection->index('scope');
        });

        // 6. Fuel Logs
        Schema::connection('mongodb')->table('fuel_logs', function (Blueprint $collection) {
            $collection->index('vehicle_id');
            $collection->index('driver_id');
            $collection->index('filled_at');
        });

        // 7. Audit Logs
        Schema::connection('mongodb')->table('audit_logs', function (Blueprint $collection) {
            $collection->index('actor_id');
            $collection->index('entity');
            $collection->index('action');
            $collection->index('timestamp');
        });

        // 8. Users
        Schema::connection('mongodb')->table('users', function (Blueprint $collection) {
            $collection->unique('email');
            $collection->index('role');
        });
    }

    public function down(): void
    {
        foreach (['vehicles', 'drivers', 'driver_documents', 'trips', 'work_orders', 'fuel_logs', 'audit_logs', 'users'] as $collection) {
            Schema::connection('mongodb')->table($collection, function (Blueprint $col) {
                $col->dropAllIndexes();
            });
        }
    }
};
