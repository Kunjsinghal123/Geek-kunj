<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ga4_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->string('property_id');
            $table->date('metric_date')->index();
            $table->string('dimension_type', 40)->index(); // date, landing_page, channel, device, country
            $table->text('dimension_value');
            $table->char('dimension_hash', 64);
            $table->unsignedBigInteger('total_users')->default(0);
            $table->unsignedBigInteger('active_users')->default(0);
            $table->unsignedBigInteger('new_users')->default(0);
            $table->unsignedBigInteger('sessions')->default(0);
            $table->unsignedBigInteger('engaged_sessions')->default(0);
            $table->decimal('engagement_rate', 8, 6)->default(0);
            $table->decimal('avg_engagement_duration', 10, 2)->default(0);
            $table->unsignedBigInteger('screen_page_views')->default(0);
            $table->timestamps();

            $table->unique(
                ['store_id', 'property_id', 'metric_date', 'dimension_type', 'dimension_hash'],
                'ga4_metrics_unique'
            );
            $table->index(['store_id', 'dimension_type', 'metric_date'], 'ga4_metrics_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ga4_metrics');
    }
};
