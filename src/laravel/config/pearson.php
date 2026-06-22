<?php
/**
 * Методология модели риска клещевых укусов (корреляция Пирсона).
 * R = (w_t * T_score + w_h * H_score) * K_loc * K_endemic * K_hum * K_extra
 * T_score — колокол Гаусса, пик +15…+22 °C.
 * H_score — линейно: <30% → 0, >80% → 1.
 * K_hum — при влажности <30% клещ неактивен (множитель ≈0).
 */
return [
    'default_weights' => [
        'nature' => ['w_temp' => 0.7, 'w_hum' => 0.3],
        'city' => ['w_temp' => 0.5, 'w_hum' => 0.5],
    ],

    'training' => [
        'window_days' => 60,
        'min_sample_size' => 30,
        'season_start_month' => 4,
        'season_start_day' => 1,
        'negative_ratio' => 3,
    ],

    'factors' => [
        'temperature' => [
            'gaussian_mean' => 18.5,
            'gaussian_std' => 4,
            'min_active' => 5,
            'max_active' => 35,
        ],
        'humidity' => [
            'min' => 30,
            'max' => 80,
            'k_hum_dry' => 30,
            'k_hum_optimal' => 70,
        ],
        'pollution' => [
            'pm25_good' => 12,
            'pm25_high' => 55,
            'default_weight' => 0.1,
        ],
        'soil_moisture' => [
            'optimal_min' => 0.4,
            'optimal_max' => 0.7,
            'dry_threshold' => 0.2,
        ],
    ],

    'modifiers' => [
        'location' => [
            'nature' => 1.0,
            'city' => 0.2,
        ],
        'endemic' => 1.5,
    ],

    'risk_thresholds' => [
        'critical' => 0.8,
        'high' => 0.5,
        'moderate' => 0.2,
        'press_release_nature' => 0.7,
    ],

    'alerts' => [
        'delta_warning' => 0.3,
        'delta_emergency' => 0.5,
        'bite_growth_percent' => 20,
        'bite_growth_days' => 3,
    ],
];
