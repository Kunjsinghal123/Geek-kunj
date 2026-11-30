<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            if (!Schema::hasColumn('stores', 'primary_domain')) {
                $table->string('primary_domain')->nullable()->after('store_domain');
            }
            if (!Schema::hasColumn('stores', 'sync_enabled')) {
                $table->boolean('sync_enabled')->default(true)->after('is_active');
            }
            if (!Schema::hasColumn('stores', 'last_synced_at')) {
                $table->timestamp('last_synced_at')->nullable()->after('uninstalled_at');
            }
        });

        Schema::table('google_accounts', function (Blueprint $table) {
            if (!Schema::hasColumn('google_accounts', 'granted_scopes')) {
                $table->text('granted_scopes')->nullable()->after('token_expires_at');
            }
            if (!Schema::hasColumn('google_accounts', 'revoked_at')) {
                $table->timestamp('revoked_at')->nullable()->after('is_connected');
            }
        });

        Schema::table('google_verifications', function (Blueprint $table) {
            if (!Schema::hasColumn('google_verifications', 'status')) {
                $table->string('status')->default('pending')->after('verified');
            }
            if (!Schema::hasColumn('google_verifications', 'html_detected')) {
                $table->boolean('html_detected')->default(false)->after('status');
            }
            if (!Schema::hasColumn('google_verifications', 'last_error')) {
                $table->text('last_error')->nullable()->after('html_detected');
            }
            if (!Schema::hasColumn('google_verifications', 'last_checked_at')) {
                $table->timestamp('last_checked_at')->nullable()->after('last_error');
            }
            if (!Schema::hasColumn('google_verifications', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('last_checked_at');
            }
        });

        Schema::table('google_search_properties', function (Blueprint $table) {
            if (!Schema::hasColumn('google_search_properties', 'status')) {
                $table->string('status')->default('not_connected')->after('is_added_to_search_console');
            }
            if (!Schema::hasColumn('google_search_properties', 'injection_method')) {
                $table->string('injection_method')->nullable()->after('status');
            }
            if (!Schema::hasColumn('google_search_properties', 'theme_id')) {
                $table->string('theme_id')->nullable()->after('injection_method');
            }
            if (!Schema::hasColumn('google_search_properties', 'meta_tag_verified_in_html')) {
                $table->boolean('meta_tag_verified_in_html')->default(false)->after('theme_id');
            }
            if (!Schema::hasColumn('google_search_properties', 'last_error')) {
                $table->text('last_error')->nullable()->after('meta_tag_verified_in_html');
            }
            if (!Schema::hasColumn('google_search_properties', 'last_checked_at')) {
                $table->timestamp('last_checked_at')->nullable()->after('last_error');
            }
            if (!Schema::hasColumn('google_search_properties', 'last_synced_at')) {
                $table->timestamp('last_synced_at')->nullable()->after('verified_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn(array_filter([
                Schema::hasColumn('stores', 'primary_domain') ? 'primary_domain' : null,
                Schema::hasColumn('stores', 'sync_enabled') ? 'sync_enabled' : null,
                Schema::hasColumn('stores', 'last_synced_at') ? 'last_synced_at' : null,
            ]));
        });

        Schema::table('google_accounts', function (Blueprint $table) {
            $table->dropColumn(array_filter([
                Schema::hasColumn('google_accounts', 'granted_scopes') ? 'granted_scopes' : null,
                Schema::hasColumn('google_accounts', 'revoked_at') ? 'revoked_at' : null,
            ]));
        });

        Schema::table('google_verifications', function (Blueprint $table) {
            $table->dropColumn(array_filter([
                Schema::hasColumn('google_verifications', 'status') ? 'status' : null,
                Schema::hasColumn('google_verifications', 'html_detected') ? 'html_detected' : null,
                Schema::hasColumn('google_verifications', 'last_error') ? 'last_error' : null,
                Schema::hasColumn('google_verifications', 'last_checked_at') ? 'last_checked_at' : null,
                Schema::hasColumn('google_verifications', 'verified_at') ? 'verified_at' : null,
            ]));
        });

        Schema::table('google_search_properties', function (Blueprint $table) {
            $table->dropColumn(array_filter([
                Schema::hasColumn('google_search_properties', 'status') ? 'status' : null,
                Schema::hasColumn('google_search_properties', 'injection_method') ? 'injection_method' : null,
                Schema::hasColumn('google_search_properties', 'theme_id') ? 'theme_id' : null,
                Schema::hasColumn('google_search_properties', 'meta_tag_verified_in_html') ? 'meta_tag_verified_in_html' : null,
                Schema::hasColumn('google_search_properties', 'last_error') ? 'last_error' : null,
                Schema::hasColumn('google_search_properties', 'last_checked_at') ? 'last_checked_at' : null,
                Schema::hasColumn('google_search_properties', 'last_synced_at') ? 'last_synced_at' : null,
            ]));
        });
    }
};
