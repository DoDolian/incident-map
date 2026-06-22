<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DistrictsSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->info('Синхронизация 146 районов Москвы (GIS-Lab)...');

        Artisan::call('geodata:sync', ['--force' => true]);
        $this->command?->line(trim(Artisan::output()));
    }
}
