<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDeliveryRequestRequest;
use App\Http\Requests\Api\V1\UpdateDeliveryRequestRequest;
use App\Http\Resources\DeliveryRequestResource;
use App\Models\DeliveryRequest;
use App\Services\DeliveryRequestService;
use App\Services\NearbyRequestFeed;
use App\Services\PriceEstimator;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeliveryRequestController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private DeliveryRequestService $deliveryRequestService) {}

    public function index(Request $request): JsonResponse
    {
        $requests = $request->user()
            ->deliveryRequests()
            ->with('stops')
            ->latest()
            ->paginate(20);

        return response()->json([
            'requests' => DeliveryRequestResource::collection($requests->getCollection()),
            'pagination' => [
                'total' => $requests->total(),
                'per_page' => $requests->perPage(),
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
            ],
        ]);
    }

    public function store(StoreDeliveryRequestRequest $request): JsonResponse
    {
        $data = $request->validated();
        $stops = $data['stops'] ?? [];
        unset($data['stops']);

        try {
            $deliveryRequest = $this->deliveryRequestService->create($request->user(), $data, $stops);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Demande créée avec succès',
            'request' => new DeliveryRequestResource($deliveryRequest),
        ], 201);
    }

    public function show(Request $request, DeliveryRequest $deliveryRequest): JsonResponse
    {
        $this->authorize('view', $deliveryRequest);

        $deliveryRequest->load(['stops', 'photos'])->loadCount('offers');

        return response()->json([
            'request' => new DeliveryRequestResource($deliveryRequest),
        ]);
    }

    public function update(UpdateDeliveryRequestRequest $request, DeliveryRequest $deliveryRequest): JsonResponse
    {
        $this->authorize('update', $deliveryRequest);

        try {
            $deliveryRequest = $this->deliveryRequestService->update($deliveryRequest, $request->validated());

            return response()->json([
                'message' => 'Demande mise à jour',
                'request' => new DeliveryRequestResource($deliveryRequest),
            ]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function patchStep(Request $request, DeliveryRequest $deliveryRequest): JsonResponse
    {
        $this->authorize('update', $deliveryRequest);

        $request->validate([
            'step' => ['required', 'string', 'in:locations,package,vehicle,pricing'],
        ]);

        try {
            $deliveryRequest = $this->deliveryRequestService->patchStep(
                $deliveryRequest,
                $request->input('step'),
                $request->all()
            );

            return response()->json([
                'message' => 'Étape enregistrée',
                'request' => new DeliveryRequestResource($deliveryRequest),
            ]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function destroy(Request $request, DeliveryRequest $deliveryRequest): JsonResponse
    {
        $this->authorize('delete', $deliveryRequest);

        try {
            $this->deliveryRequestService->cancel($deliveryRequest);

            return response()->json(['message' => 'Demande annulée']);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function cancel(Request $request, DeliveryRequest $deliveryRequest): JsonResponse
    {
        $this->authorize('delete', $deliveryRequest);
        $request->validate(['cancellation_reason' => ['required', 'string', 'max:500']]);

        try {
            $deliveryRequest = $this->deliveryRequestService->cancel($deliveryRequest, $request->input('cancellation_reason'));

            return response()->json([
                'message' => 'Demande annulée',
                'request' => new DeliveryRequestResource($deliveryRequest),
            ]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function browse(Request $request): JsonResponse
    {
        $query = DeliveryRequest::open()
            ->with('stops')
            ->withCount('offers')
            ->latest();

        if ($request->filled('search')) {
            $search = mb_strtolower($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(title) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(description) LIKE ?', ["%{$search}%"]);
            });
        }

        if ($request->filled('budget_min')) {
            $query->where('budget_min', '>=', $request->input('budget_min'));
        }

        if ($request->filled('budget_max')) {
            $query->where('budget_max', '<=', $request->input('budget_max'));
        }

        $requests = $query->paginate(20);

        return response()->json([
            'requests' => DeliveryRequestResource::collection($requests->getCollection()),
            'pagination' => [
                'total' => $requests->total(),
                'per_page' => $requests->perPage(),
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
            ],
        ]);
    }

    /**
     * US-401 — open requests near the driver (default 15 km, max 50 km).
     * Falls back to the driver's last reported GPS position.
     */
    public function nearby(Request $request, NearbyRequestFeed $feed): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'radius_km' => ['nullable', 'numeric', 'min:1', 'max:50'],
            'vehicle_type' => ['nullable', 'string', 'max:50'],
        ]);

        $user = $request->user();
        $profile = $user->driverProfile;

        $lat = $validated['latitude'] ?? $profile?->current_latitude;
        $lng = $validated['longitude'] ?? $profile?->current_longitude;

        if ($lat === null || $lng === null) {
            return response()->json(['message' => 'Position inconnue : activez la localisation.'], 422);
        }

        $requests = $feed->find(
            $user,
            (float) $lat,
            (float) $lng,
            (float) ($validated['radius_km'] ?? config('inhaz.nearby_radius_km', 15)),
            $validated['vehicle_type'] ?? null,
        );

        return response()->json(['requests' => $requests]);
    }

    public function publish(Request $request, DeliveryRequest $deliveryRequest): JsonResponse
    {
        $this->authorize('update', $deliveryRequest);

        try {
            $deliveryRequest = $this->deliveryRequestService->publish($deliveryRequest);

            return response()->json([
                'message' => 'Demande publiée',
                'request' => new DeliveryRequestResource($deliveryRequest),
            ]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** US-303 — recommended price for this request (owner), or ad-hoc via ?distance_km. */
    public function priceEstimate(Request $request, DeliveryRequest $deliveryRequest, PriceEstimator $estimator): JsonResponse
    {
        abort_unless($deliveryRequest->user_id === $request->user()->id, 403);
        $v = $request->validate([
            'vehicle_type' => ['nullable', 'string', 'max:30'],
            'distance_km' => ['nullable', 'numeric', 'min:0', 'max:2000'],
        ]);

        $vehicle = $v['vehicle_type'] ?? $deliveryRequest->vehicle_type;
        $distance = isset($v['distance_km']) ? (float) $v['distance_km'] : $estimator->distanceKm($deliveryRequest);
        if (! $vehicle || $distance === null) {
            return response()->json(['message' => 'Renseignez le trajet et le véhicule pour obtenir une estimation.'], 422);
        }

        try {
            return response()->json(['estimate' => $estimator->estimate($vehicle, $distance)]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
