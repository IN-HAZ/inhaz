<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TripStatus;
use App\Http\Controllers\Controller;
use App\Models\Rating;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * US-403 §4.3 — what a client sees before accepting/countering an offer:
 * rating breakdown, completed trips, vehicle, verification badge.
 * No phone number / plate (shared only once a trip exists).
 */
class DriverPublicProfileController extends Controller
{
    public function __invoke(User $user): JsonResponse
    {
        $profile = $user->driverProfile()->with('vehicle')->first();
        abort_unless($profile, 404);

        $ratings = Rating::where('reviewee_id', $user->id);
        $breakdown = (clone $ratings)->selectRaw('score, count(*) as total')->groupBy('score')->pluck('total', 'score');

        return response()->json([
            'driver' => [
                'id' => $user->id,
                'name' => $user->name,
                'verified' => $profile->isApproved(),
                'member_since' => $user->created_at?->toIso8601String(),
                'rating_avg' => round((float) ((clone $ratings)->avg('score') ?? 0), 2),
                'rating_count' => (clone $ratings)->count(),
                'rating_breakdown' => collect(range(5, 1))->mapWithKeys(fn ($s) => [$s => (int) ($breakdown[$s] ?? 0)]),
                'completed_trips' => Trip::forDriver($user)->where('status', TripStatus::Delivered)->count(),
                'vehicle' => $profile->vehicle ? [
                    'brand' => $profile->vehicle->brand,
                    'model' => $profile->vehicle->model,
                    'type' => $profile->vehicle->type,
                    'photos' => $profile->vehicle->photos ?? [],
                ] : null,
                'recent_reviews' => (clone $ratings)->whereNotNull('comment')->latest()->limit(5)
                    ->get(['score', 'comment', 'created_at']),
            ],
        ]);
    }
}
