<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            if (! Schema::hasColumn('incidents', 'temperature_2m')) {
                $table->decimal('temperature_2m', 5, 2)->nullable();
            }
            $table->integer('humidity')->nullable();
            $table->string('location_type')->nullable(); // nature, city
            $table->foreignId('district_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_infected')->nullable();
            $table->string('disease_type')->nullable(); // encephalitis, borreliosis
            $table->decimal('soil_temperature_6cm', 5, 2)->nullable();
            $table->integer('weather_code')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            $table->dropColumn([
                'temperature_2m',
                'humidity',
                'location_type',
                'district_id',
                'is_infected',
                'disease_type',
                'soil_temperature_6cm',
                'weather_code'
            ]);
        });
    }
};