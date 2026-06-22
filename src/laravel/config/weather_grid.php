<?php

/**
 * Опорные точки погодной сетки по Москве.
 * Прогноз и архив: интерполяция IDW к центроиду каждого района.
 *
 * WEATHER_GRID_POINTS=7  — только core (быстрее)
 * WEATHER_GRID_POINTS=21 — core + extended (точнее)
 */
return [
    'point_count' => (int) env('WEATHER_GRID_POINTS', 7),

    // Минимум якорей для расчёта (доля от настроенных и абсолютный порог)
    'min_coverage_ratio' => 0.5,
    'min_points_absolute' => 3,

    'core' => [
        ['id' => 'center', 'name' => 'Центр', 'lat' => 55.751, 'lon' => 37.618],
        ['id' => 'north', 'name' => 'Север', 'lat' => 55.890, 'lon' => 37.520],
        ['id' => 'south', 'name' => 'Юг', 'lat' => 55.620, 'lon' => 37.620],
        ['id' => 'east', 'name' => 'Восток', 'lat' => 55.760, 'lon' => 37.820],
        ['id' => 'west', 'name' => 'Запад', 'lat' => 55.740, 'lon' => 37.400],
        ['id' => 'zelenograd', 'name' => 'Зеленоград', 'lat' => 55.988, 'lon' => 37.189],
        ['id' => 'tinao', 'name' => 'ТиНАО', 'lat' => 55.550, 'lon' => 37.480],
    ],

    'extended' => [
        ['id' => 'nw', 'name' => 'СЗ', 'lat' => 55.850, 'lon' => 37.350],
        ['id' => 'ne', 'name' => 'СВ', 'lat' => 55.860, 'lon' => 37.750],
        ['id' => 'sw', 'name' => 'ЮЗ', 'lat' => 55.630, 'lon' => 37.420],
        ['id' => 'se', 'name' => 'ЮВ', 'lat' => 55.630, 'lon' => 37.780],
        ['id' => 'khimki', 'name' => 'Север (Химки)', 'lat' => 55.910, 'lon' => 37.400],
        ['id' => 'lyubertsy', 'name' => 'Восток (Люберцы)', 'lat' => 55.680, 'lon' => 37.880],
        ['id' => 'odintsovo', 'name' => 'Запад (Одинцово)', 'lat' => 55.710, 'lon' => 37.280],
        ['id' => 'butovo', 'name' => 'Юг (Бутово)', 'lat' => 55.530, 'lon' => 37.550],
        ['id' => 'izmailovo', 'name' => 'Измайлово', 'lat' => 55.785, 'lon' => 37.785],
        ['id' => 'sokolniki', 'name' => 'Сокольники', 'lat' => 55.795, 'lon' => 37.675],
        ['id' => 'troitsk', 'name' => 'Троицк', 'lat' => 55.485, 'lon' => 37.305],
        ['id' => 'shcherbinka', 'name' => 'Щербинка', 'lat' => 55.505, 'lon' => 37.565],
        ['id' => 'mitino', 'name' => 'Митино', 'lat' => 55.845, 'lon' => 37.365],
        ['id' => 'marino', 'name' => 'Марьино', 'lat' => 55.655, 'lon' => 37.745],
    ],
];
