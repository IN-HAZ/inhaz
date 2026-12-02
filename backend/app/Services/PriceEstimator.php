<?php

namespace App\Services;

use App\Models\DeliveryRequest;

/**
 * US-303 — recommended price = base + distance_km × per_km (per vehicle),
 * floored at the platform minimum, shown as a ±8 % range rounded to 10 MAD.
 *
 * Distance is the straight-line path through the stops × ROAD_FACTOR until
 * a routing API (Google Directions, US-302) is wired in.
 */
class PriceEstimator
{
    public const ROAD_FACTOR = 1.3;

    /** Mobile vehicle ids ↔ legacy grid keys. */
    private const ALIASES = ['van' => 'fourgonnette', 'truck' => 'camion'];

    public function __construct(private SystemSettings $settings) {}

    public function estimate(string $vehicleType, float $distanceKm): array
    {
        $grid = $this->settings->get(SystemSettings::PRICING_GRID, []);
        $key = self::ALIASES[$vehicleType] ?? $vehicleType;
        $rate = $grid[$key] ?? $grid[array_search($key, self::ALIASES, true) ?: ''] ?? null;
        if (! $rate) {
            throw new \DomainException("Type de véhicule inconnu : {$vehicleType}");
        }

        $min = $this->settings->float(SystemSettings::MIN_PRICE);
        $price = max($min, (float) $rate['base'] + $distanceKm * (float) $rate['per_km']);

        return [
            'vehicle_type' => $vehicleType,
            'distance_km' => round($distanceKm, 1),
            'recommended_price' => round($price),
            'min' => max($min, round($price * 0.92 / 10) * 10),
            'max' => max($min, round($price * 1.08 / 10) * 10),
            'base' => (float) $rate['base'],
            'per_km' => (float) $rate['per_km'],
        ];
    }

    public function distanceKm(DeliveryRequest $request): ?float
    {
        $points = $request->stops()
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->orderByRaw("CASE WHEN type = 'PICKUP' THEN 0 ELSE 1 END")->orderBy('order')
            ->get(['latitude', 'longitude']);
        if ($points->count() < 2) {
            return null;
        }

        $km = 0.0;
        for ($i = 1; $i < $points->count(); $i++) {
            $km += self::haversine($points[$i - 1]->latitude, $points[$i - 1]->longitude, $points[$i]->latitude, $points[$i]->longitude);
        }

        return $km * self::ROAD_FACTOR;
    }

    public static function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
