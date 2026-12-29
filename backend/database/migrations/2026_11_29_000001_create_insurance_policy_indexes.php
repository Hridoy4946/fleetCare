<?php

use App\Support\MongoConnection;
use App\Support\MongoIndexes;
use Illuminate\Database\Migrations\Migration;

/**
 * Feature 15 — Insurance Policy & Expiry Notification Pipeline
 *
 * Creates MongoDB indexes for the insurance_policies collection.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = MongoConnection::client()->selectDatabase(
            config('database.connections.mongodb.database')
        );

        $col = $db->selectCollection('insurance_policies');

        // Composite index for fleet-wide scans by vehicle, type, status
        MongoIndexes::ensure($col, ['vehicle_id' => 1, 'policy_type' => 1, 'status' => 1], []);

        // Index for expiry-date range queries (scanAndNotify, getExpiringPolicies)
        MongoIndexes::ensure($col, ['expiry_date' => 1], []);

        // Sparse unique index on policy_number (optional field)
        MongoIndexes::ensure($col, ['policy_number' => 1], ['unique' => true, 'sparse' => true]);
    }

    public function down(): void
    {
        // Retain indexes to avoid data issues on rollback
    }
};
