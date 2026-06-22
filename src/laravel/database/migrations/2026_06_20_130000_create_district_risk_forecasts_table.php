<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('district_risk_forecasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('district_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->decimal('risk_score', 5, 4);
            $table->string('zone_type', 16)->default('city');
            $table->decimal('avg_temperature', 5, 2)->nullable();
            $table->integer('avg_humidity')->nullable();
            $table->decimal('delta', 5, 4)->nullable();
            $table->string('risk_level')->nullable();
            $table->json('weather_raw')->nullable();
            $table->json('factors')->nullable();
            $table->string('weather_source')->nullable();
            $table->timestamps();

            $table->unique(['district_id', 'date']);
            $table->index(['date', 'risk_score']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('district_risk_forecasts');
    }
};
