<?php

/**
 * Архив рисков: только сезон активности клещей (1 апр — 1 ноя).
 */
return [
    'season' => [
        'start_month' => 4,
        'start_day' => 1,
        'end_month' => 11,
        'end_day' => 1,
    ],

    'timezone' => 'Europe/Moscow',

    // Часы для усреднения дневной погоды из архива Open-Meteo
    'daytime_hours' => [8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20],

    'api' => [
        'timeout' => 45,
        'retries' => 3,
        'retry_delay_seconds' => 3,
        'request_delay_ms' => 400,
    ],

    // Сетка опорных точек — см. config/weather_grid.php (WEATHER_GRID_POINTS=7|21)
    'weather' => [
        'mode' => 'grid-idw',
    ],
];
