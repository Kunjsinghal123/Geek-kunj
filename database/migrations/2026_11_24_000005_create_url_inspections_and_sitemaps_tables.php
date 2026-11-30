<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('url_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->string('site_url');
            $table->string('inspected_url', 2048);
            $table->string('verdict')->nullable();
            $table->string('coverage_state')->nullable();
            $table->string('indexing_state')->nullable();
            $table->timestamp('last_crawl_time')->nullable();
            $table->string('google_canonical', 2048)->nullable();
            $table->string('user_canonical', 2048)->nullable();
            $table->string('mobile_usability_verdict')->nullable();
            $table->string('rich_results_verdict')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamp('inspected_at')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'inspected_at']);
        });

        Schema::create('sitemaps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->string('site_url');
            $table->string('path');
            $table->string('type')->nullable();
            $table->boolean('is_pending')->default(false);
            $table->boolean('is_sitemaps_index')->default(false);
            $table->timestamp('last_submitted')->nullable();
            $table->timestamp('last_downloaded')->nullable();
            $table->unsignedInteger('warnings')->default(0);
            $table->unsignedInteger('errors')->default(0);
            $table->json('contents')->nullable();
            $table->timestamps();

            $table->unique(['store_id', 'site_url', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sitemaps');
        Schema::dropIfExists('url_inspections');
    }
};
