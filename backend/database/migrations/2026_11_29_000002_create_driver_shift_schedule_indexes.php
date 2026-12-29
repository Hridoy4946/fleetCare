<?php

use App\Support\MongoIndexes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection('mongodb')->getMongoDB();
        MongoIndexes::ensure($db->selectCollection('driver_shifts'), ['driver_id' => 1, 'starts_at' => 1, 'ends_at' => 1], ['name' => 'driver_shift_window']);
    }

    public function down(): void
    {
        DB::connection('mongodb')->getMongoDB()->selectCollection('driver_shifts')->dropIndex('driver_shift_window');
    }
};
