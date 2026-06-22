<?php

namespace Database\Seeders;

use App\Models\ModelWeight;
use Illuminate\Database\Seeder;

class PearsonModelSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['nature', 'city'] as $zone) {
            $defaults = config("pearson.default_weights.{$zone}")
                ?? config('pearson.default_weights.city');

            ModelWeight::updateOrCreate(
                ['zone_type' => $zone],
                [
                    'w_temp' => $defaults['w_temp'],
                    'w_hum' => $defaults['w_hum'],
                    'r_temp' => null,
                    'r_hum' => null,
                    'sample_size' => 0,
                    'last_update' => now(),
                    'metadata' => [
                        'source' => 'default_config',
                        'factor_stats' => null,
                    ],
                ]
            );
        }
    }
}
