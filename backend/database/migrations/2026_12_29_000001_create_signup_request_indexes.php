<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Only one pending sign-up request per email; rejected emails may ask again. */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('mongodb')->getDatabase()->selectCollection('signup_requests')->createIndex(
            ['email' => 1],
            ['unique' => true, 'partialFilterExpression' => ['status' => 'Pending'], 'name' => 'signup_one_pending_per_email']
        );
    }

    public function down(): void
    {
        DB::connection('mongodb')->getDatabase()->selectCollection('signup_requests')->dropIndex('signup_one_pending_per_email');
    }
};
