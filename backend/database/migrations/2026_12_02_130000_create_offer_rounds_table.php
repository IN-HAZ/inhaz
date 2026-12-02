<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-403 — multi-round negotiation.
 *
 * One offer row per (request, driver) stays the unit the client accepts;
 * every proposal (driver bid, client counter, driver re-counter) is an
 * immutable offer_rounds row. offers.price is always the latest proposal and
 * offers.awaiting says whose turn it is to answer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->string('awaiting', 10)->default('client')->after('status');
        });

        Schema::create('offer_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->string('proposed_by', 10); // client | driver
            $table->decimal('price', 10, 2);
            $table->string('message', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['offer_id', 'id']);
        });

        // Existing offers: their current price is the driver's opening bid.
        DB::statement("INSERT INTO offer_rounds (offer_id, proposed_by, price, message, created_at)
            SELECT id, 'driver', price, message, created_at FROM offers");
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_rounds');
        Schema::table('offers', fn (Blueprint $t) => $t->dropColumn('awaiting'));
    }
};
