<?php

namespace Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use MongoDB\Laravel\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FleetCare — MongoDB Index Migrations
 *
 * MongoDB collections are schema-less, but indexes are defined here
 * using the laravel-mongodb Blueprint macros.
 *
 * Run with: php artisan migrate
 */
return new class extends Migration
{
    protected $connection = 'mongodb';

    public function up(): void
    {
        // ---------------------------------------------------------------
        // vehicles
        // ---------------------------------------------------------------
        Schema::connection('mongodb')->table('vehicles', function (Blueprint $collection) {
            $collection->unique('plate_number');
            $collection->unique('engine_number');
            $collection->unique('chassis_number');
            $collection->index('lifecycle_state');
            $collection->index('department');
            $collection->index('insurance_expiry');
            $collection->index('registration_expiry');
            $collection->index('odometer_km');
        });

        // ---------------------------------------------------------------
        // drivers
        // ---------------------------------------------------------------
        Schema::connection('mongodb')->table('drivers', function (Blueprint $collection) {
            $collection->unique('NID');
            $collection->unique('license_number');
            $collection->unique('employee_id');
            $collection->index('user_id');
            $collection->index('status');
            $collection->index('license_expiry');
            $collection->index('medical_clearance_expiry');
        });

        // ---------------------------------------------------------------
        // trips
        // ---------------------------------------------------------------
        Schema::connection('mongodb')->table('trips', function (Blueprint $collection) {
            $collection->index('vehicle_id');
            $collection->index('driver_id');
            $collection->index('status');
            $collection->index('scheduled_time');
            $collection->index('actual_end_time');
        });

        // ---------------------------------------------------------------
        // work_orders
        // ---------------------------------------------------------------
        Schema::connection('mongodb')->table('work_orders', function (Blueprint $collection) {
            $collection->index('vehicle_id');
            $collection->index('status');
            $collection->index('scope');
            $collection->index('scheduled_date');
        });

        // ---------------------------------------------------------------
        // fuel_logs
        // ---------------------------------------------------------------
        Schema::connection('mongodb')->table('fuel_logs', function (Blueprint $collection) {
            $collection->index('vehicle_id');
            $collection->index('driver_id');
            $collection->index('filled_at');
        });

        // ---------------------------------------------------------------
        // audit_logs
        // ---------------------------------------------------------------
        Schema::connection('mongodb')->table('audit_logs', function (Blueprint $collection) {
            $collection->index('actor_id');
            $collection->index('entity');
            $collection->index('action');
            $collection->index('timestamp');
        });

        // ---------------------------------------------------------------
        // users
        // ---------------------------------------------------------------
        Schema::connection('mongodb')->table('users', function (Blueprint $collection) {
            $collection->unique('email');
            $collection->index('role');
        });
    }

    public function down(): void
    {
        // Drop indexes (collections remain intact)
        foreach (['vehicles', 'drivers', 'trips', 'work_orders', 'fuel_logs', 'audit_logs', 'users'] as $collection) {
            Schema::connection('mongodb')->table($collection, function (Blueprint $col) {
                $col->dropAllIndexes();
            });
        }
    }
};

