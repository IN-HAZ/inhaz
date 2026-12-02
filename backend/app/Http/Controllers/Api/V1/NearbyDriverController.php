<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DriverProfileStatus;
use App\Http\Controllers\Controller;
use App\Models\DriverProfile;
use App\Models\Rating;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Online, approved drivers around a point — client home map (W9).
 * Positions older than 10 minutes are treated as offline.
 */
class NearbyDriverController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $v = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_km' => ['nullable', 'numeric', 'min:1', 'max:30'],
        ]);

        $lat = (float) $v['latitude'];
        $lng = (float) $v['longitude'];
        $radiusKm = (float) ($v['radius_km'] ?? 10);
        $dLat = $radiusKm / 111.0;
        $dLng = $radiusKm / (111.0 * max(cos(deg2rad($lat)), 0.01));

        $profiles = DriverProfile::query()
            ->with(['user', 'vehicle'])
            ->where('status', DriverProfileStatus::Approved)
            ->where('is_online', true)
            ->where('last_online_at', '>=', now()->subMinutes(10))
            ->where('user_id', '!=', $request->user()->id)
            ->whereBetween('current_latitude', [$lat - $dLat, $lat + $dLat])
            ->whereBetween('current_longitude', [$lng - $dLng, $lng + $dLng])
            ->limit(50)
            ->get();

        $ratings = Rating::whereIn('reviewee_id', $profiles->pluck('user_id'))
            ->selectRaw('reviewee_id, avg(score) as avg_score')
            ->groupBy('reviewee_id')
            ->pluck('avg_score', 'reviewee_id');

        return response()->json([
            'drivers' => $profiles->map(fn (DriverProfile $p) => [
                'id' => $p->user_id,
                'name' => $p->user?->name ?? 'Chauffeur',
                'rating' => round((float) ($ratings[$p->user_id] ?? 5), 1),
                'vehicle' => trim(($p->vehicle?->brand ?? '').' '.($p->vehicle?->model ?? '')),
                // Plate is not public: show only the last characters.
                'registration_number' => $p->vehicle ? '•••'.substr($p->vehicle->registration_number, -3) : '',
                'online' => true,
                'position' => ['latitude' => (float) $p->current_latitude, 'longitude' => (float) $p->current_longitude],
            ])->values(),
        ]);
    }
}
