<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TripStatus;
use App\Http\Controllers\Controller;
use App\Models\CommissionSettlement;
use App\Models\Trip;
use App\Services\CommissionLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * US-602 — driver's commission ledger: balance owed vs. cap, and a merged
 * timeline of commission debits (delivered trips) and settlements (credits).
 */
class DriverLedgerController extends Controller
{
    public function __invoke(Request $request, CommissionLedger $ledger): JsonResponse
    {
        $user = $request->user();
        $profile = $user->driverProfile()->first();
        abort_unless($profile, 404);

        $debits = Trip::forDriver($user)->where('status', TripStatus::Delivered)
            ->whereNotNull('commission_amount')->latest('delivered_at')->limit(100)->get()
            ->map(fn (Trip $t) => [
                'type' => 'commission',
                'id' => 'trip-'.$t->id,
                'trip_id' => $t->id,
                'amount' => -1 * (float) $t->commission_amount,
                'gross' => (float) $t->agreed_price,
                'rate' => (float) $t->commission_rate,
                'at' => ($t->delivered_at ?? $t->updated_at)?->toIso8601String(),
            ]);

        $credits = CommissionSettlement::where('driver_profile_id', $profile->id)->latest('settled_at')->limit(100)->get()
            ->map(fn (CommissionSettlement $s) => [
                'type' => 'settlement',
                'id' => 'settlement-'.$s->id,
                'trip_id' => null,
                'amount' => (float) $s->amount,
                'reference' => $s->reference_number,
                'at' => $s->settled_at?->toIso8601String(),
            ]);

        $balance = (float) $profile->commission_balance;
        $max = $ledger->maxDebt();

        return response()->json([
            'balance_due' => $balance,
            'max_debt' => $max,
            'rate_percent' => $ledger->currentRate(),
            'blocked' => $ledger->isOverDebtLimit($profile),
            'gross_earnings' => (float) Trip::forDriver($user)->where('status', TripStatus::Delivered)->sum('agreed_price'),
            'entries' => $debits->concat($credits)->sortByDesc('at')->values(),
        ]);
    }
}
