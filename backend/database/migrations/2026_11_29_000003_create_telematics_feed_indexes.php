<?php

use App\Support\MongoIndexes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $events = DB::connection('mongodb')->getMongoDB()->selectCollection('telematics_events');
        MongoIndexes::ensure($events, ['vehicle_id' => 1, 'recorded_at' => -1], ['name' => 'vehicle_gps_time']);
        MongoIndexes::ensure($events, ['trip_id' => 1, 'recorded_at' => -1], ['name' => 'trip_gps_time']);
    }

    public function down(): void
    {
        $events = DB::connection('mongodb')->getMongoDB()->selectCollection('telematics_events');
        $events->dropIndex('vehicle_gps_time');
        $events->dropIndex('trip_gps_time');
    }
};
