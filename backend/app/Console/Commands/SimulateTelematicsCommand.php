<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SimulateTelematicsCommand extends Command
{
    protected $signature = 'fleetcare:simulate-telematics {vehicle : Vehicle ID from FleetCare}';
    protected $description = 'Send three sample GPS events through the configured FleetCare API';

    public function handle(): int
    {
        $token = config('fleetcare.telematics_token');
        if (! $token) {
            $this->error('Set FLEETCARE_TELEMATICS_TOKEN before running the simulator.');

            return self::FAILURE;
        }

        $timestamp = now()->utc();
        $events = [];
        foreach ([32, 47, 12] as $index => $speed) {
            $events[] = [
                'vehicle_id' => $this->argument('vehicle'),
                'event_id' => (string) Str::uuid(),
                'recorded_at' => $timestamp->copy()->addSeconds($index)->toIso8601String(),
                'latitude' => 23.8103 + $index * 0.001,
                'longitude' => 90.4125 + $index * 0.001,
                'speed_kmh' => $speed,
                'event_type' => $index === 2 ? 'harsh_braking' : 'position',
            ];
        }

        try {
            $response = Http::acceptJson()->withToken($token)->timeout(8)
                ->post(rtrim(config('app.url'), '/').'/api/telematics/ping', ['events' => $events]);
        } catch (ConnectionException $e) {
            $this->error('Could not reach FleetCare. Check APP_URL and start the application.');

            return self::FAILURE;
        }

        if (! $response->successful()) {
            $this->error("FleetCare returned HTTP {$response->status()}: ".($response->json('message') ?? 'GPS feed rejected.'));

            return self::FAILURE;
        }

        $this->info($response->json('accepted').' GPS events accepted.');

        return self::SUCCESS;
    }
}
