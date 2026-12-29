<?php

use Illuminate\Database\Migrations\Migration;
use MongoDB\Laravel\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Indexes for Feature 6. Does not modify existing Trip or User records. */
return new class extends Migration
{
    protected $connection = 'mongodb';

    public function up(): void
    {
        Schema::connection('mongodb')->table('client_bookings', function (Blueprint $collection) {
            $collection->index('client_id');
            $collection->index('status');
            $collection->index('created_at');
            $collection->index('requested_start');
            $collection->index('trip_id');
        });
        Schema::connection('mongodb')->table('trips', function (Blueprint $collection) {
            $collection->index('client_booking_id');
        });
    }

    public function down(): void
    {
        Schema::connection('mongodb')->table('client_bookings', function (Blueprint $collection) {
            $collection->dropIndex('client_id_1');
            $collection->dropIndex('status_1');
            $collection->dropIndex('created_at_1');
            $collection->dropIndex('requested_start_1');
            $collection->dropIndex('trip_id_1');
        });
        Schema::connection('mongodb')->table('trips', function (Blueprint $collection) {
            $collection->dropIndex('client_booking_id_1');
        });
    }
};
