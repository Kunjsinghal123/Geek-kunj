<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_console_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->string('site_url');
            $table->date('metric_date')->index();
            $table->string('dimension_type', 40)->index(); // date, query, page, country, device, search_appearance
            $table->text('dimension_value');
            $table->char('dimension_hash', 64);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->decimal('ctr', 8, 6)->default(0);
            $table->decimal('position', 8, 2)->default(0);
            $table->timestamps();

            $table->unique(
                ['store_id', 'site_url', 'metric_date', 'dimension_type', 'dimension_hash'],
                'sc_metrics_unique'
            );
            $table->index(['store_id', 'dimension_type', 'metric_date'], 'sc_metrics_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_console_metrics');
    }
};
