<?php
namespace Database\Seeders;

use App\Models\ClientBooking;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/** Optional, repeatable demo data for Feature 6. Does not truncate collections. */
class ClientBookingDemoSeeder extends Seeder
{
    public function run(): void
    {
        $client = User::firstOrCreate(['email' => 'client.demo@fleetcare.app'], [
            'name' => 'FleetCare Demo Client',
            'password' => Hash::make('DemoClient!2026'),
            'role' => User::ROLE_INTERNAL_CLIENT,
            'department' => 'Operations',
            'is_active' => true,
        ]);

        foreach ([
            ['pickup_location' => 'Dhaka Head Office', 'dropoff_location' => 'Chattogram Warehouse', 'load_size' => '10 boxes / 300 kg', 'purpose' => 'Urgent inventory delivery', 'hours' => 72],
            ['pickup_location' => 'Banani Office', 'dropoff_location' => 'Uttara Branch', 'load_size' => '3 passengers', 'passenger_count' => 3, 'purpose' => 'Interdepartmental meeting', 'hours' => 120],
        ] as $details) {
            $ref = $details['purpose'];
            $hours = $details['hours'];
            unset($details['hours']);
            ClientBooking::firstOrCreate(
                ['client_id' => (string)$client->getKey(), 'purpose' => $ref],
                $details + [
                    'department' => 'Operations',
                    'requested_start' => now()->addHours($hours),
                    'requested_end' => now()->addHours($hours + 3),
                    'status' => ClientBooking::STATUS_PENDING,
                    'trip_id' => null,
                    'status_history' => [[
                        'event' => 'Requested', 'detail' => 'Demo transport request',
                        'at' => now()->toIso8601String(), 'actor_id' => (string)$client->getKey(),
                    ]],
                ]
            );
        }
        $this->command?->info('Feature 6 demo client and pending bookings ready. Change the demo password outside local testing.');
    }
}
