<?php

namespace App\Services;

use App\Models\Trip;
use Illuminate\Support\Facades\URL;

/** US-601 §4.2 — receipt payload, signed (HMAC) and shared by API + web view. */
class ReceiptBuilder
{
    public function build(Trip $trip, string $locale = 'fr'): array
    {
        $trip->loadMissing(['deliveryRequest.stops', 'client', 'driver', 'payment']);
        $req = $trip->deliveryRequest;
        $origin = $req?->stops->firstWhere('type', 'PICKUP');
        $destination = $req?->stops->where('type', 'DESTINATION')->sortBy('order')->last();
        $price = (float) $trip->agreed_price;
        $commission = (float) ($trip->commission_amount ?? 0);

        $data = [
            'number' => $trip->payment?->transaction_ref ?? 'COD-'.$trip->id,
            'trip_id' => $trip->id,
            'locale' => $locale,
            'rtl' => $locale === 'ar',
            'client_name' => $trip->client?->name,
            'driver_name' => $trip->driver?->name,
            'vehicle_type' => $req?->vehicle_type,
            'origin' => $origin?->address,
            'destination' => $destination?->address,
            'picked_up_at' => $trip->picked_up_at?->toIso8601String(),
            'delivered_at' => $trip->delivered_at?->toIso8601String(),
            'payment_method' => 'cash_on_delivery',
            'currency' => 'MAD',
            'items' => [
                ['label' => 'fare', 'amount' => $price],
            ],
            'total' => $price,
            // Commission is owed by the driver to the platform; the client pays
            // only the agreed fare (no VAT invoiced by inHaz on COD trips).
            'commission_note' => ['rate_percent' => (float) $trip->commission_rate, 'amount' => $commission],
        ];

        $data['signature'] = hash_hmac('sha256', json_encode($data), (string) config('app.key'));
        $data['download_url'] = URL::temporarySignedRoute('receipts.show', now()->addDay(), ['trip' => $trip->id, 'lang' => $locale]);

        return $data;
    }
}
