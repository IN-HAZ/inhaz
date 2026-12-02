<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 02 §2.3: trips.delivery_request_id and trips.offer_id are UNIQUE.
 * Database-level guarantee that a request can never produce two trips,
 * on top of the row lock taken in OfferService::accept().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->unique('delivery_request_id');
            $table->unique('offer_id');
        });

        Schema::table('driver_profiles', function (Blueprint $table) {
            $table->unique('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropUnique(['delivery_request_id']);
            $table->dropUnique(['offer_id']);
        });

        Schema::table('driver_profiles', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
        });
    }
};
