<?php

/*
|--------------------------------------------------------------------------
| FleetCare — Motiur Rahman Mim (Member 4) module settings
|--------------------------------------------------------------------------
|
| Owned by Features 7, 8, 13, 16 and 17. Kept separate from the shared
| config/fleetcare.php so teammate edits there can never conflict with this
| file. Read values with config('motiur.<key>').
|
*/

return [

    // -----------------------------------------------------------------------
    // Feature 7 — Fuel consumption anomaly detection
    // -----------------------------------------------------------------------

    // A refuel is flagged when its km/L deviates from the vehicle's moving
    // average by more than this percentage (either direction).
    'fuel_anomaly_tolerance_percent' => (float) env('FLEETCARE_FUEL_ANOMALY_TOLERANCE_PERCENT', 20.0),

    // Number of previous refuels per vehicle used to build the km/L baseline.
    'fuel_moving_average_window' => (int) env('FLEETCARE_FUEL_MOVING_AVERAGE_WINDOW', 5),

    // -----------------------------------------------------------------------
    // Feature 16 — Driver performance scorecards
    // -----------------------------------------------------------------------

    // Composite scores (0–100) below this value raise a warning for the driver.
    'driver_score_warning_threshold' => (float) env('FLEETCARE_DRIVER_SCORE_WARNING_THRESHOLD', 60.0),

    // Weight of each component in the composite score. Must sum to 1.0.
    'score_weights' => [
        'telematics' => 0.35, // harsh braking / acceleration / speeding events
        'on_time'    => 0.25, // trips completed within the planned window
        'incidents'  => 0.25, // reported incidents where the driver was at fault
        'fuel'       => 0.15, // km/L versus the vehicle's moving average
    ],

    // -----------------------------------------------------------------------
    // Role groups used by routes/motiur.php and the sidebar partial
    // -----------------------------------------------------------------------
    // Plain strings rather than User::ROLE_* constants, because the User model
    // defines different role constants on different team branches.
    'roles' => [
        'fleet_manager'  => ['super_admin', 'admin', 'fleet_manager', 'manager'],
        'company_driver' => ['driver'],
    ],

];
