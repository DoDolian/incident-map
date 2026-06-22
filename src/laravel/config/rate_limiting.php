<?php

return [
    /*
    | Публичные эндпоинты погоды/риска (Open-Meteo). Лимит на IP.
    */
    'weather_api' => [
        'max_attempts' => (int) env('RATE_LIMIT_WEATHER_PER_MIN', 30),
    ],
];
