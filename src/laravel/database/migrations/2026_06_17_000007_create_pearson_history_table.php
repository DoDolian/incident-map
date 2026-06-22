<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pearson_history', function (Blueprint $table) {
            $table->id();
            $table->string('zone_type'); // nature, city
            $table->decimal('w_temp', 5, 4);
            $table->decimal('w_hum', 5, 4);
            $table->decimal('r_temp', 5, 4)->nullable();
            $table->decimal('r_hum', 5, 4)->nullable();
            $table->integer('sample_size');
            $table->date('calculated_at');
            $table->json('metadata')->nullable();
            $table->timestamps();
            
            $table->index(['zone_type', 'calculated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pearson_history');
    }
};