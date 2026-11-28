<?php

/**
 * Vendor Performance Scoring Configuration
 *
 * Feature 3: Third-Party Vendor & Repair Shop Directory with Performance Scoring
 * Student: Projukti Sinha (23301518)
 */

return [

    /*
    |--------------------------------------------------------------------------
    | Performance Scoring Weights
    |--------------------------------------------------------------------------
    |
    | Weights for each component of the vendor performance score.
    | Must sum to 1.0. Adjust to prioritize different aspects.
    |
    | completion — Ratio of completed orders to total non-rejected (default: 0.30)
    | on_time    — Timeliness of work completion vs scheduled date  (default: 0.40)
    | invoice    — Accuracy of final cost vs estimated cost         (default: 0.30)
    |
    */

    'performance_weights' => [
        'completion' => (float) env('VENDOR_WEIGHT_COMPLETION', 0.30),
        'on_time'    => (float) env('VENDOR_WEIGHT_ON_TIME',    0.40),
        'invoice'    => (float) env('VENDOR_WEIGHT_INVOICE',    0.30),
    ],

];
