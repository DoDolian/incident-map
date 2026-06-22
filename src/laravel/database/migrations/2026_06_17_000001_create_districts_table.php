<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use MatanYadaev\EloquentSpatial\Enums\Srid;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('districts', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->geography('geom', subtype: 'polygon', srid: Srid::WGS84->value)->nullable();
            $table->integer('population')->nullable();
            $table->boolean('is_endemic')->default(false);
            $table->json('endemic_diseases')->nullable(); // ['encephalitis', 'borreliosis']
            $table->string('code')->nullable(); // Код района для API
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('districts');
    }
};