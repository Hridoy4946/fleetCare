<?php

return [
    'service_interval_km' => (float) env('FLEETCARE_DEFAULT_SERVICE_INTERVAL_KM', 10000),
    'maintenance_grace_km' => (float) env('FLEETCARE_MAINTENANCE_GRACE_KM', 500),
    'maintenance_warning_days' => (int) env('FLEETCARE_MAINTENANCE_WARNING_DAYS', 7),
    'maintenance_grace_days' => (int) env('FLEETCARE_MAINTENANCE_GRACE_DAYS', 7),
    'min_tread_mm' => (float) env('FLEETCARE_TIRE_MIN_TREAD_MM', 3),
    'insurance_alert_thresholds' => [30, 15, 7, 1],
];
