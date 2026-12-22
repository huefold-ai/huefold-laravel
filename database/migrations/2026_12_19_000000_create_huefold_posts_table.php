<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('huefold_posts', function (Blueprint $table): void {
            $table->id();
            $table->string('remote_id', 40)->unique();
            $table->string('slug', 160)->index();
            $table->string('status', 20);
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('sequence')->default(0);
            $table->string('title', 300);
            $table->string('seo_title', 120);
            $table->string('seo_description', 320);
            $table->string('canonical_url', 1000);
            $table->longText('html');
            $table->longText('text');
            $table->json('images')->nullable();
            $table->json('json_ld')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('unpublished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('huefold_posts');
    }
};
