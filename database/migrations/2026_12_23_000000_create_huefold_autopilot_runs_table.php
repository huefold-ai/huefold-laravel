<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('huefold_autopilot_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('user_id', 64);
            // Made once per press of the button: a double click finds the same run.
            $table->string('client_key', 64);
            $table->string('article', 100);
            $table->string('status', 20)->default('processing');
            $table->string('generation_id', 60)->nullable();
            $table->json('request');
            $table->json('answer')->nullable();
            $table->unsignedInteger('credits_used')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'client_key']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('huefold_autopilot_runs');
    }
};
