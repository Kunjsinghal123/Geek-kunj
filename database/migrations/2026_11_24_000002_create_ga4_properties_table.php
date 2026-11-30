<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ga4_properties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->string('property_id');
            $table->string('property_name')->nullable();
            $table->string('account_name')->nullable();
            $table->string('measurement_id')->nullable();
            $table->string('time_zone')->nullable();
            $table->string('currency_code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['store_id', 'property_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ga4_properties');
    }
};
