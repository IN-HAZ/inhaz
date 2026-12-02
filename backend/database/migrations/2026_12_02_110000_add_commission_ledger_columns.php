<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-803 — commission ledger (spec 07 §2).
 *
 * trips.commission_rate   snapshot (%) at trip creation, immutable.
 * trips.commission_amount computed at delivery, immutable.
 * driver_profiles.commission_balance  platform debt (MAD), never negative.
 *
 * The pre-existing `wallet_balance` stored debt as a negative number; it is
 * carried over into commission_balance and no longer read by the app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->decimal('commission_rate', 5, 2)->nullable()->after('final_price');
            $table->decimal('commission_amount', 10, 2)->nullable()->after('commission_rate');
        });

        Schema::table('driver_profiles', function (Blueprint $table) {
            $table->decimal('commission_balance', 10, 2)->default(0)->after('wallet_balance');
        });

        DB::table('driver_profiles')
            ->where('wallet_balance', '<', 0)
            ->update(['commission_balance' => DB::raw('-wallet_balance')]);
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['commission_rate', 'commission_amount']);
        });

        Schema::table('driver_profiles', function (Blueprint $table) {
            $table->dropColumn('commission_balance');
        });
    }
};
