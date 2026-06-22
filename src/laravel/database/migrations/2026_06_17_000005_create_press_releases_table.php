<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('press_releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('district_id')->constrained()->cascadeOnDelete();
            $table->decimal('risk_score', 5, 4);
            $table->decimal('delta', 5, 4)->nullable();
            $table->string('trigger_type'); // high_risk, anomaly, endemic
            $table->text('message');
            $table->string('title')->nullable();
            $table->boolean('published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->json('extra_data')->nullable();
            $table->timestamps();
            
            $table->index(['published', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('press_releases');
    }
};