<?php

return [
    'organization' => env('UTRANSIT_ORGANIZATION', 'Daffodil International University (DIU)'),
    'tagline' => env('UTRANSIT_TAGLINE', 'Your Campus. Your Bus. Live.'),
    'demo_mode' => (bool) env('UTRANSIT_DEMO_MODE', true),

    'gps' => [
        // Maximum acceptable reported GPS accuracy (meters) before heavy penalty / rejection
        'max_accuracy_meters' => (float) env('UTRANSIT_GPS_MAX_ACCURACY_M', 120.0),
        'ideal_accuracy_meters' => (float) env('UTRANSIT_GPS_IDEAL_ACCURACY_M', 20.0),

        // Maximum plausible bus speed (km/h) before flagging as spoof / teleportation
        'max_speed_kmh' => (float) env('UTRANSIT_GPS_MAX_SPEED_KMH', 110.0),

        // Maximum distance from route corridor (meters) before flagging deviation
        'route_corridor_meters' => (float) env('UTRANSIT_GPS_ROUTE_CORRIDOR_M', 250.0),
        'route_deviation_meters' => (float) env('UTRANSIT_GPS_ROUTE_DEVIATION_M', 600.0),

        // Maximum timestamp skew (seconds) between client reported_at and server now()
        'max_clock_skew_seconds' => (int) env('UTRANSIT_GPS_MAX_CLOCK_SKEW_S', 180),

        // Confidence thresholds (0-100)
        'live_min_confidence' => (float) env('UTRANSIT_GPS_LIVE_MIN_CONFIDENCE', 55.0),
        'single_contributor_max_confidence' => (float) env('UTRANSIT_GPS_SINGLE_MAX_CONFIDENCE', 76.0),

        // Freshness windows (seconds)
        'live_freshness_seconds' => (int) env('UTRANSIT_GPS_LIVE_FRESHNESS_S', 180),
        'estimated_window_seconds' => (int) env('UTRANSIT_GPS_ESTIMATED_WINDOW_S', 900),
        'aggregation_window_seconds' => (int) env('UTRANSIT_GPS_AGGREGATION_WINDOW_S', 120),

        // Outlier distance threshold (meters) when >= 3 independent contributors exist
        'outlier_distance_meters' => (float) env('UTRANSIT_GPS_OUTLIER_DISTANCE_M', 350.0),

        // Bus stopped speed threshold (km/h)
        'stopped_speed_kmh' => (float) env('UTRANSIT_GPS_STOPPED_SPEED_KMH', 3.0),

        // Data retention policy for raw gps_reports (days)
        'raw_report_retention_days' => (int) env('UTRANSIT_GPS_RETENTION_DAYS', 14),
    ],

    'eta' => [
        'default_speed_kmh' => (float) env('UTRANSIT_ETA_DEFAULT_SPEED_KMH', 24.0),
        'min_speed_kmh' => (float) env('UTRANSIT_ETA_MIN_SPEED_KMH', 8.0),
        'default_dwell_seconds' => (int) env('UTRANSIT_ETA_DEFAULT_DWELL_S', 45),
    ],
];
