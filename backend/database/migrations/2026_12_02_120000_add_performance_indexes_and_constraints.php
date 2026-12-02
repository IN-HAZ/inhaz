<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-804 — indexes & constraints from spec 02 §3.
 *
 * Deviation from the spec: delivery_requests has no origin_latitude /
 * origin_longitude columns — coordinates live on request_stops — so the
 * nearby-feed index is (type, latitude, longitude) on request_stops.
 * (messages(delivery_request_id, created_at) is created with the table.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('driver_profiles', function (Blueprint $table) {
            $table->index(['current_latitude', 'current_longitude'], 'driver_profiles_geo_index');
            $table->index(['status', 'is_online'], 'driver_profiles_status_online_index');
        });

        Schema::table('delivery_requests', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'delivery_requests_status_created_index');
            $table->index(['user_id', 'created_at'], 'delivery_requests_user_created_index');
        });

        Schema::table('request_stops', function (Blueprint $table) {
            $table->index(['type', 'latitude', 'longitude'], 'request_stops_type_geo_index');
            $table->index(['delivery_request_id', 'order'], 'request_stops_request_order_index');
        });

        Schema::table('offers', function (Blueprint $table) {
            $table->index(['delivery_request_id', 'status'], 'offers_request_status_index');
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->unique('registration_number');
        });

        Schema::table('driver_documents', function (Blueprint $table) {
            $table->index(['driver_profile_id', 'status'], 'driver_documents_profile_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('driver_documents', fn (Blueprint $t) => $t->dropIndex('driver_documents_profile_status_index'));
        Schema::table('vehicles', fn (Blueprint $t) => $t->dropUnique(['registration_number']));
        Schema::table('offers', fn (Blueprint $t) => $t->dropIndex('offers_request_status_index'));
        Schema::table('request_stops', function (Blueprint $t) {
            $t->dropIndex('request_stops_type_geo_index');
            $t->dropIndex('request_stops_request_order_index');
        });
        Schema::table('delivery_requests', function (Blueprint $t) {
            $t->dropIndex('delivery_requests_status_created_index');
            $t->dropIndex('delivery_requests_user_created_index');
        });
        Schema::table('driver_profiles', function (Blueprint $t) {
            $t->dropIndex('driver_profiles_geo_index');
            $t->dropIndex('driver_profiles_status_online_index');
        });
    }
};
