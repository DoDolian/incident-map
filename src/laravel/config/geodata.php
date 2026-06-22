<?php

return [
    /*
    | GIS-Lab: 146 муниципальных образований Москвы (включая Новую Москву).
    | Источник: https://gis-lab.info/qa/moscow-atd.html
    | Зеркало в QMS NextGIS: https://qms.nextgis.com/geoservices/6386/
    */
    'moscow_municipal_geojson_url' => env(
        'GEODATA_MOSCOW_MO_URL',
        'https://gis-lab.info/data/mos-adm/mo.geojson'
    ),

    'moscow_admin_okrug_geojson_url' => env(
        'GEODATA_MOSCOW_AO_URL',
        'https://gis-lab.info/data/mos-adm/ao.geojson'
    ),

    /*
    | GeoJSON MO oblast (районы области) — Overpass, admin_level=6.
    | Опционально: php artisan geodata:sync --with-mo-oblast
    */
    'mo_oblast_overpass_relation' => 'RU-MOS',

    'local_paths' => [
        'municipal' => resource_path('geodata/moscow_districts.geojson'),
        'admin_okrug' => resource_path('geodata/moscow_admin_okrugs.geojson'),
        'mo_oblast' => resource_path('geodata/mo_oblast_districts.geojson'),
    ],

    'overpass' => [
        'url' => env('OVERPASS_URL', 'https://overpass-api.de/api/interpreter'),
        'timeout' => 20,
        'cache_ttl' => 86400,
    ],

    'nominatim' => [
        'url' => env('NOMINATIM_URL', 'https://nominatim.openstreetmap.org'),
        'cache_ttl' => 86400,
    ],

    // Радиус поиска инцидентов (метры) для spatial-запросов
    'incident_search_radius_m' => (int) env('GEODATA_INCIDENT_RADIUS_M', 500),

    /*
    | Официальные парки Москвы (data.mos.ru, набор 1465 «Парковые территории»).
    | Импорт: php artisan geodata:import-parks-csv
    */
    'moscow_parks_csv' => env(
        'GEODATA_MOSCOW_PARKS_CSV',
        resource_path('geodata/data-1465-parks.csv')
    ),
    'moscow_parks_geojson' => resource_path('geodata/moscow_parks_official.geojson'),

    // Минимальный «размер» полигона (символы Geodata) для фильтра «крупные парки» на карте
    'large_park_geodata_min' => (int) env('GEODATA_LARGE_PARK_GEODATA_MIN', 2000),
];
