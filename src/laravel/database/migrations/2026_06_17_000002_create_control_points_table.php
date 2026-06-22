<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use MatanYadaev\EloquentSpatial\Enums\Srid;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('control_points', function (Blueprint $table) {
            $table->id();
            $table->date('check_date');
            $table->foreignId('district_id')->constrained()->cascadeOnDelete();
            $table->string('zone_type'); // nature, city
            $table->decimal('temperature', 5, 2)->nullable();
            $table->integer('humidity')->nullable();
            $table->integer('bites_count')->default(0);
            $table->geography('location', subtype: 'point', srid: Srid::WGS84->value)->nullable();
            $table->json('weather_extra')->nullable(); // дополнительные метеоданные
            $table->timestamps();
            
            $table->unique(['check_date', 'district_id', 'zone_type']);
            $table->index(['district_id', 'check_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('control_points');
    }
};