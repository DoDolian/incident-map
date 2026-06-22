<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('district_risks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('district_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->decimal('risk_score', 5, 4);
            $table->decimal('avg_temperature', 5, 2)->nullable();
            $table->integer('avg_humidity')->nullable();
            $table->decimal('delta', 5, 4)->nullable(); // изменение за сутки
            $table->string('risk_level')->nullable(); // low, moderate, high, critical
            $table->string('trigger_type')->nullable(); // high_risk, anomaly
            $table->json('factors')->nullable(); // детали расчета
            $table->timestamps();
            
            $table->unique(['district_id', 'date']);
            $table->index(['date', 'risk_score']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('district_risks');
    }
};