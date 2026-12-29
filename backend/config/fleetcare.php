<?php

return [
    'telematics_token' => env('FLEETCARE_TELEMATICS_TOKEN'),
    'telematics_simulator' => env('FLEETCARE_TELEMATICS_SIMULATOR', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),
    'telematics_geocoding_url' => env('FLEETCARE_GEOCODING_URL', 'https://photon.komoot.io/api/'),
    'telematics_geocoding_country' => env('FLEETCARE_GEOCODING_COUNTRY', 'BD'),
    'minimum_driver_rest_minutes' => (int) env('FLEETCARE_MINIMUM_DRIVER_REST_MINUTES', 15),
    'service_interval_km' => (float) env('FLEETCARE_DEFAULT_SERVICE_INTERVAL_KM', 10000),
    'maintenance_grace_km' => (float) env('FLEETCARE_MAINTENANCE_GRACE_KM', 500),
    'maintenance_warning_days' => (int) env('FLEETCARE_MAINTENANCE_WARNING_DAYS', 7),
    'maintenance_grace_days' => (int) env('FLEETCARE_MAINTENANCE_GRACE_DAYS', 7),
    'min_tread_mm' => (float) env('FLEETCARE_TIRE_MIN_TREAD_MM', 3),
    'insurance_alert_thresholds' => [30, 15, 7, 1],
];
