<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('google_search_properties', function (Blueprint $table) {
            if (!Schema::hasColumn('google_search_properties', 'is_selected')) {
                $table->boolean('is_selected')->default(false)->after('is_added_to_search_console');
            }
            if (!Schema::hasColumn('google_search_properties', 'permission_level')) {
                $table->string('permission_level', 60)->nullable()->after('property_type');
            }
            if (!Schema::hasColumn('google_search_properties', 'injection_status')) {
                $table->string('injection_status', 40)->default('pending')->after('status');
            }
            if (!Schema::hasColumn('google_search_properties', 'active_theme_name')) {
                $table->string('active_theme_name')->nullable()->after('theme_id');
            }
            if (!Schema::hasColumn('google_search_properties', 'last_injected_at')) {
                $table->timestamp('last_injected_at')->nullable()->after('active_theme_name');
            }
            if (!Schema::hasColumn('google_search_properties', 'live_check_status')) {
                $table->string('live_check_status', 40)->default('pending')->after('meta_tag_verified_in_html');
            }
            if (!Schema::hasColumn('google_search_properties', 'detected_token')) {
                $table->text('detected_token')->nullable()->after('live_check_status');
            }
            if (!Schema::hasColumn('google_search_properties', 'live_check_http_status')) {
                $table->unsignedSmallInteger('live_check_http_status')->nullable()->after('detected_token');
            }
            if (!Schema::hasColumn('google_search_properties', 'live_check_final_url')) {
                $table->string('live_check_final_url', 2048)->nullable()->after('live_check_http_status');
            }
        });

        Schema::table('seo_sync_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('seo_sync_logs', 'source')) {
                $table->string('source', 40)->default('all')->after('sync_type');
            }
            if (!Schema::hasColumn('seo_sync_logs', 'start_date')) {
                $table->date('start_date')->nullable()->after('records_synced');
            }
            if (!Schema::hasColumn('seo_sync_logs', 'end_date')) {
                $table->date('end_date')->nullable()->after('start_date');
            }
        });
    }

    public function down(): void
    {
        Schema::table('google_search_properties', function (Blueprint $table) {
            $cols = array_filter([
                Schema::hasColumn('google_search_properties', 'is_selected') ? 'is_selected' : null,
                Schema::hasColumn('google_search_properties', 'permission_level') ? 'permission_level' : null,
                Schema::hasColumn('google_search_properties', 'injection_status') ? 'injection_status' : null,
                Schema::hasColumn('google_search_properties', 'active_theme_name') ? 'active_theme_name' : null,
                Schema::hasColumn('google_search_properties', 'last_injected_at') ? 'last_injected_at' : null,
                Schema::hasColumn('google_search_properties', 'live_check_status') ? 'live_check_status' : null,
                Schema::hasColumn('google_search_properties', 'detected_token') ? 'detected_token' : null,
                Schema::hasColumn('google_search_properties', 'live_check_http_status') ? 'live_check_http_status' : null,
                Schema::hasColumn('google_search_properties', 'live_check_final_url') ? 'live_check_final_url' : null,
            ]);
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('seo_sync_logs', function (Blueprint $table) {
            $cols = array_filter([
                Schema::hasColumn('seo_sync_logs', 'source') ? 'source' : null,
                Schema::hasColumn('seo_sync_logs', 'start_date') ? 'start_date' : null,
                Schema::hasColumn('seo_sync_logs', 'end_date') ? 'end_date' : null,
            ]);
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
