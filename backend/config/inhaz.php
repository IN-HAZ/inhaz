<?php

return [
    /*
    |--------------------------------------------------------------------------
    | inHAZ Platform Configuration Settings
    |--------------------------------------------------------------------------
    |
    | Configuration options for driver commission limits, pricing grids,
    | and operational thresholds across the inHAZ platform.
    |
    */

    // Floor for proposed prices and driver bids (spec 05, US-401 §4.2).
    'min_price_mad' => (float) env('MIN_PRICE_MAD', 20.00),

    'max_commission_debt_mad' => (float) env('MAX_COMMISSION_DEBT_MAD', 200.00),

    'default_commission_rate' => (float) env('DEFAULT_COMMISSION_RATE', 0.10),

    // Defaults for App\Services\SystemSettings when no DB row exists (spec 07).
    'commission_rate_percent' => (float) env('COMMISSION_RATE_PERCENT', 12.50),

    // Per-vehicle pricing grid (MAD) used by the price recommender (US-303).
    'pricing_grid' => [
        'moto' => ['base' => 20, 'per_km' => 2.5],
        'triporteur' => ['base' => 25, 'per_km' => 4.0],
        'fourgonnette' => ['base' => 50, 'per_km' => 7.0],
        'camion' => ['base' => 100, 'per_km' => 12.0],
    ],

    // US-401: default driver feed radius.
    'nearby_radius_km' => (float) env('NEARBY_RADIUS_KM', 15),

    'location_update_interval_sec' => (int) env('LOCATION_UPDATE_INTERVAL_SEC', 10),
];
