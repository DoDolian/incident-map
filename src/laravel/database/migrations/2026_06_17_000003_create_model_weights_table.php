<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('model_weights', function (Blueprint $table) {
            $table->id();
            $table->string('zone_type')->unique(); // nature, city
            $table->decimal('w_temp', 5, 4)->default(0.5);
            $table->decimal('w_hum', 5, 4)->default(0.5);
            $table->decimal('r_temp', 5, 4)->nullable();
            $table->decimal('r_hum', 5, 4)->nullable();
            $table->integer('sample_size')->default(0);
            $table->timestamp('last_update')->nullable();
            $table->json('metadata')->nullable(); // дополнительная информация
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('model_weights');
    }
};