<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CommissionSettlement;
use App\Models\DriverProfile;
use App\Models\Payment;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Platform commission ledger (US-803 / spec 07 §2).
 *
 * Every balance mutation locks the driver_profiles row so concurrent trip
 * completions and admin settlements serialise.
 */
class CommissionLedger
{
    public function __construct(private SystemSettings $settings) {}

    /** Rate (%) to snapshot on a new trip. */
    public function currentRate(): float
    {
        return round($this->settings->float(SystemSettings::COMMISSION_RATE), 2);
    }

    public static function amountFor(float $agreedPrice, float $ratePercent): float
    {
        return round($agreedPrice * $ratePercent / 100, 2);
    }

    /**
     * Book the commission of a just-delivered trip and record the COD
     * payment. MUST be called inside the transaction that marks the trip
     * delivered (TripService::transition).
     */
    public function recordDelivery(Trip $trip): void
    {
        $rate = $trip->commission_rate !== null ? (float) $trip->commission_rate : $this->currentRate();
        $amount = self::amountFor((float) $trip->agreed_price, $rate);

        $trip->forceFill([
            'commission_rate' => $rate,
            'commission_amount' => $amount,
        ])->save();

        $profile = DriverProfile::where('user_id', $trip->driver_user_id)->lockForUpdate()->first();
        if ($profile) {
            $profile->increment('commission_balance', $amount);
        }

        Payment::firstOrCreate(
            ['trip_id' => $trip->id],
            [
                'method' => Payment::METHOD_CASH,
                'amount' => $trip->agreed_price,
                'status' => Payment::STATUS_COMPLETED,
                'transaction_ref' => Payment::referenceFor($trip),
            ]
        );
    }

    /**
     * Admin records an out-of-band payment from the driver (spec 07 §2.4).
     * The amount is capped at the outstanding balance so it never goes negative.
     */
    public function settle(DriverProfile $profile, float $amount, string $reference, User $admin): CommissionSettlement
    {
        if ($amount <= 0) {
            throw new \DomainException('Le montant du règlement doit être positif.');
        }

        return DB::transaction(function () use ($profile, $amount, $reference, $admin) {
            $profile = DriverProfile::lockForUpdate()->findOrFail($profile->id);

            $before = (float) $profile->commission_balance;
            $applied = round(min($amount, $before), 2);

            if ($applied <= 0) {
                throw new \DomainException('Aucune commission due pour ce chauffeur.');
            }

            $profile->update(['commission_balance' => round($before - $applied, 2)]);

            $settlement = $profile->commissionSettlements()->create([
                'amount' => $applied,
                'reference_number' => $reference,
                'settled_by' => $admin->id,
                'settled_at' => now(),
            ]);

            AuditLog::record('commission.settled', $profile,
                ['commission_balance' => $before],
                ['commission_balance' => $before - $applied, 'amount' => $applied, 'reference' => $reference],
                $admin,
            );

            return $settlement;
        });
    }

    public function maxDebt(): float
    {
        return $this->settings->float(SystemSettings::MAX_DRIVER_DEBT);
    }

    /** Spec 07 §2.3: blocked once the balance *exceeds* the max debt. */
    public function isOverDebtLimit(DriverProfile $profile): bool
    {
        return (float) $profile->commission_balance > $this->maxDebt();
    }
}
