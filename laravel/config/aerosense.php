<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Identity
    |--------------------------------------------------------------------------
    */
    'name'    => 'AeroSenseV2',
    'version' => '2.0',
    'university' => 'Universitas Diponegoro',

    /*
    |--------------------------------------------------------------------------
    | Monitoring Stats (shown on Dashboard hero)
    |--------------------------------------------------------------------------
    */
    'total_faculties'  => 12,                          // node prototipe (ID 13) tidak dihitung
    'monitoring_hours' => '24/7',
    'model_accuracy'   => 91,                          // XGBoost v4 temp/humidity R²≈0.91
    'model_name'       => 'AeroSense v2 (XGBoost v4)',
    'model_algorithm'  => 'XGBoost',
    'prediction_hours' => 1,                           // 60-minute ahead forecast

    /*
    |--------------------------------------------------------------------------
    | Air Quality Status Thresholds — Permenkes RI No. 2 Tahun 2023 (SBMKL)
    |--------------------------------------------------------------------------
    | Baik    : seluruh parameter (CO₂, suhu, kelembapan) memenuhi standar
    | Waspada : minimal satu parameter berada di luar batas standar
    */
    'thresholds' => [
        'co2_max'  => 1000, // ppm (≤ 1000 memenuhi)
        'temp_min' => 18,   // °C  (18–30 memenuhi)
        'temp_max' => 30,   // °C
        'hum_min'  => 40,   // %RH (40–60 memenuhi)
        'hum_max'  => 60,   // %RH
    ],

    /*
    |--------------------------------------------------------------------------
    | Real-Time Polling Interval (seconds) — used by JavaScript
    |--------------------------------------------------------------------------
    */
    'polling_interval' => 30,

    /*
    |--------------------------------------------------------------------------
    | Historical Trend Default Range (days)
    |--------------------------------------------------------------------------
    */
    'trend_days' => 30,

];
