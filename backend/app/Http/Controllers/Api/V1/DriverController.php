<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TripStatus;
use App\Events\DriverLocationUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDriverDocumentRequest;
use App\Http\Resources\DriverDocumentResource;
use App\Http\Resources\DriverProfileResource;
use App\Http\Resources\VehicleResource;
use App\Models\Trip;
use App\Services\CommissionLedger;
use App\Services\DriverService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DriverController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private DriverService $driverService) {}

    public function apply(Request $request): JsonResponse
    {
        try {
            $profile = $this->driverService->apply($request->user());

            return response()->json([
                'message' => 'Candidature chauffeur créée.',
                'driver_profile' => new DriverProfileResource($profile),
            ], 201);
        } catch (\DomainException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'driver_profile' => new DriverProfileResource($request->user()->driverProfile),
            ], 422);
        }
    }

    public function profile(Request $request): JsonResponse
    {
        $driverProfile = $request->user()->driverProfile;

        return response()->json([
            'driver_profile' => new DriverProfileResource($driverProfile->load(['vehicle', 'documents'])),
        ]);
    }

    public function storeDocument(StoreDriverDocumentRequest $request): JsonResponse
    {
        $driverProfile = $request->user()->driverProfile;
        $this->authorize('storeDocument', $driverProfile);

        $document = $this->driverService->storeDocument(
            $driverProfile,
            $request->validated('type'),
            $request->file('file'),
            $request->validated('expires_at') ?? null
        );

        return response()->json([
            'message' => 'Document téléchargé.',
            'document' => new DriverDocumentResource($document),
        ], 201);
    }

    public function listDocuments(Request $request): JsonResponse
    {
        $driverProfile = $request->user()->driverProfile;

        return response()->json([
            'documents' => DriverDocumentResource::collection($driverProfile->documents),
        ]);
    }

    public function storeVehicle(Request $request): JsonResponse
    {
        $driverProfile = $request->user()->driverProfile;
        $this->authorize('storeVehicle', $driverProfile);

        $validated = $request->validate([
            'brand' => 'required|string|max:255',
            'model' => 'required|string|max:255',
            'registration_number' => 'required|string|max:255',
        ]);

        $vehicle = $this->driverService->storeVehicle($driverProfile, $validated);

        return response()->json([
            'message' => 'Véhicule enregistré.',
            'vehicle' => new VehicleResource($vehicle),
        ]);
    }

    public function dashboardSummary(Request $request): JsonResponse
    {
        $user = $request->user();
        $driverProfile = $user->driverProfile;
        $todayStart = now()->startOfDay();

        $completedTripsTodayQuery = Trip::forDriver($user)
            ->where('status', TripStatus::Delivered)
            ->where('delivered_at', '>=', $todayStart);

        $completedTripsToday = $completedTripsTodayQuery->count();
        $todayEarnings = (float) $completedTripsTodayQuery->sum('agreed_price');

        // Real ledger balance (US-803), not a per-day estimate.
        $commissionBalance = (float) $driverProfile->commission_balance;
        $activeTrip = Trip::forDriver($user)->active()->first();

        return response()->json([
            'is_online' => (bool) $driverProfile->is_online,
            'today_earnings_mad' => round($todayEarnings, 2),
            'commission_balance_mad' => round($commissionBalance, 2),
            'max_driver_debt_mad' => app(CommissionLedger::class)->maxDebt(),
            'completed_trips_today' => $completedTripsToday,
            'active_trip_id' => $activeTrip?->id,
            'driver_status' => $driverProfile->status->value,
        ]);
    }

    public function toggleOnline(Request $request): JsonResponse
    {
        $driverProfile = $request->user()->driverProfile;
        $this->authorize('toggleOnline', $driverProfile);

        $goingOnline = ! $driverProfile->is_online;

        if ($goingOnline) {
            if (! $driverProfile->isApproved()) {
                return response()->json([
                    'message' => 'Votre compte doit être approuvé par un administrateur pour passer en ligne.',
                ], 422);
            }

            $ledger = app(CommissionLedger::class);
            if ($ledger->isOverDebtLimit($driverProfile)) {
                // Spec 07 §2.3 / US-803: 403 + explicit threshold message.
                $limit = (int) $ledger->maxDebt();

                return response()->json([
                    'message' => "Commission balance threshold reached ({$limit} MAD). Please settle your platform fees to continue receiving requests.",
                    'commission_balance_mad' => (float) $driverProfile->commission_balance,
                    'max_driver_debt_mad' => $ledger->maxDebt(),
                ], 403);
            }
        }

        $driverProfile->update([
            'is_online' => $goingOnline,
            'last_online_at' => now(),
        ]);

        return response()->json([
            'message' => $goingOnline ? 'Vous êtes maintenant en ligne.' : 'Vous êtes maintenant hors ligne.',
            'is_online' => (bool) $driverProfile->is_online,
        ]);
    }

    public function updateLocation(Request $request): JsonResponse
    {
        $driverProfile = $request->user()->driverProfile;
        $this->authorize('updateLocation', $driverProfile);

        $validated = $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'heading' => 'nullable|numeric|between:0,360',
            'speed' => 'nullable|numeric|min:0',
        ]);

        $driverProfile->update([
            'current_latitude' => $validated['latitude'],
            'current_longitude' => $validated['longitude'],
            'last_online_at' => now(),
        ]);

        // US-502: relay the ping to the client of the driver's active trip.
        $activeTrip = Trip::forDriver($request->user())->active()->latest()->first();
        if ($activeTrip) {
            try {
                DriverLocationUpdated::dispatch(
                    $activeTrip->id,
                    (float) $validated['latitude'],
                    (float) $validated['longitude'],
                    isset($validated['heading']) ? (float) $validated['heading'] : null,
                    isset($validated['speed']) ? (float) $validated['speed'] : null,
                );
            } catch (\Throwable $e) {
                // WebSocket server down must not break location persistence.
                report($e);
            }
        }

        return response()->json([
            'message' => 'Position GPS mise à jour.',
            'is_online' => (bool) $driverProfile->is_online,
            'active_trip_id' => $activeTrip?->id,
        ]);
    }
}
