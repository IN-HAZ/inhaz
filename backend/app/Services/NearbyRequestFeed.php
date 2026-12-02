<?php

namespace App\Services;

use App\Models\DeliveryRequest;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * US-401 §4.1 — OPEN requests whose pickup is within a radius of the driver.
 *
 * Two-step query: a lat/lng bounding box (served by the
 * request_stops_type_geo_index, US-804) narrows candidates, then the exact
 * great-circle (haversine) distance filters and orders them.
 */
class NearbyRequestFeed
{
    private const EARTH_RADIUS_M = 6371000;

    /**
     * NearbyRequest shape for one request (used by the realtime feed, where the
     * distance to each listening driver is unknown → 0, the client recomputes).
     */
    public static function present(DeliveryRequest $request): ?array
    {
        $request->loadMissing('stops');
        $pickup = $request->stops->firstWhere('type', 'PICKUP');
        $destination = $request->stops->where('type', 'DESTINATION')->last();

        if (! $pickup || $pickup->latitude === null || $pickup->longitude === null) {
            return null;
        }

        return [
            'id' => $request->id,
            'title' => $request->title,
            'description' => $request->description,
            'vehicle_type' => $request->vehicle_type,
            'proposed_price' => $request->proposed_price,
            'budget_max' => $request->budget_max,
            'preferred_date' => $request->preferred_date?->toIso8601String(),
            'pickup_address' => (string) $pickup->address,
            'destination_address' => (string) $destination?->address,
            'distance_m' => 0,
            'position' => ['latitude' => (float) $pickup->latitude, 'longitude' => (float) $pickup->longitude],
            'created_at' => $request->created_at?->toIso8601String(),
        ];
    }

    public function find(User $driver, float $lat, float $lng, float $radiusKm, ?string $vehicleType = null, int $limit = 50): Collection
    {
        $radiusM = $radiusKm * 1000;
        $dLat = rad2deg($radiusM / self::EARTH_RADIUS_M);
        $dLng = rad2deg($radiusM / self::EARTH_RADIUS_M / max(cos(deg2rad($lat)), 0.01));

        // Clamp the acos() argument: floating error can push it past 1 → NaN.
        $distanceSql = sprintf(
            '%d * acos(least(1.0, greatest(-1.0, cos(radians(?)) * cos(radians(p.latitude)) * cos(radians(p.longitude) - radians(?)) + sin(radians(?)) * sin(radians(p.latitude)))))',
            self::EARTH_RADIUS_M
        );

        $rows = DB::table('delivery_requests as r')
            ->join('request_stops as p', function ($join) {
                $join->on('p.delivery_request_id', '=', 'r.id')->where('p.type', '=', 'PICKUP');
            })
            ->where('r.status', 'OPEN')
            ->where('r.user_id', '!=', $driver->id)
            ->whereBetween('p.latitude', [$lat - $dLat, $lat + $dLat])
            ->whereBetween('p.longitude', [$lng - $dLng, $lng + $dLng])
            ->when($vehicleType, function ($q) use ($vehicleType) {
                $q->where(function ($q) use ($vehicleType) {
                    $q->whereNull('r.vehicle_type')
                        ->orWhereIn('r.vehicle_type', ['any', mb_strtolower($vehicleType)]);
                });
            })
            ->whereRaw("{$distanceSql} <= ?", [$lat, $lng, $lat, $radiusM])
            ->orderByRaw("{$distanceSql} asc", [$lat, $lng, $lat])
            ->limit($limit)
            ->select(['r.id', 'p.latitude', 'p.longitude', 'p.address as pickup_address'])
            ->selectRaw("{$distanceSql} as distance_m", [$lat, $lng, $lat])
            ->get();

        if ($rows->isEmpty()) {
            return collect();
        }

        // Earliest PICKUP per request (a request may have several stops).
        $rows = $rows->unique('id')->values();

        $requests = DeliveryRequest::with('destinations')
            ->whereIn('id', $rows->pluck('id'))
            ->get()
            ->keyBy('id');

        return $rows->map(function ($row) use ($requests) {
            $request = $requests[$row->id];

            return [
                'id' => $request->id,
                'title' => $request->title,
                'description' => $request->description,
                'vehicle_type' => $request->vehicle_type,
                'proposed_price' => $request->proposed_price,
                'budget_max' => $request->budget_max,
                'preferred_date' => $request->preferred_date?->toIso8601String(),
                'pickup_address' => (string) $row->pickup_address,
                'destination_address' => (string) optional($request->destinations->last())->address,
                'distance_m' => (int) round($row->distance_m),
                'position' => ['latitude' => (float) $row->latitude, 'longitude' => (float) $row->longitude],
                'created_at' => $request->created_at?->toIso8601String(),
            ];
        });
    }
}
