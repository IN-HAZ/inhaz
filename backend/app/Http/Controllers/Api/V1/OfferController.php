<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RejectOfferRequest;
use App\Http\Requests\Api\V1\StoreOfferRequest;
use App\Http\Resources\OfferResource;
use App\Http\Resources\TripResource;
use App\Models\DeliveryRequest;
use App\Models\Offer;
use App\Services\OfferService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OfferController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private OfferService $offerService) {}

    public function store(StoreOfferRequest $request, DeliveryRequest $deliveryRequest): JsonResponse
    {
        $this->authorize('create', [Offer::class, $deliveryRequest]);

        try {
            $offer = $this->offerService->store($deliveryRequest, $request->user(), $request->validated('price'), $request->validated('message'));

            return response()->json([
                'message' => 'Offre soumise avec succès',
                'offer' => new OfferResource($offer),
            ], 201);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function index(Request $request, DeliveryRequest $deliveryRequest): JsonResponse
    {
        $this->authorize('viewAny', [Offer::class, $deliveryRequest]);

        $offers = $deliveryRequest->offers()->with(['driver', 'rounds'])->latest()->get();

        return response()->json(['offers' => OfferResource::collection($offers)]);
    }

    public function accept(Request $request, Offer $offer): JsonResponse
    {
        $this->authorize('accept', $offer);

        try {
            $trip = $this->offerService->accept($offer, $request->user());
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Offre acceptée',
            'offer' => new OfferResource($offer->fresh()),
            'trip' => new TripResource($trip),
            'trip_id' => $trip->id,
        ]);
    }

    /** US-403 — counter-offer by whoever's turn it is. */
    public function counter(Request $request, Offer $offer): JsonResponse
    {
        $this->authorize('counter', $offer);
        $validated = $request->validate([
            'price' => ['required', 'numeric', 'min:1'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $offer = $this->offerService->counter($offer, $request->user(), (float) $validated['price'], $validated['message'] ?? null);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Contre-offre envoyée', 'offer' => new OfferResource($offer)]);
    }

    /** Driver's own offer on a request, with negotiation history (US-403). */
    public function mine(Request $request, DeliveryRequest $deliveryRequest): JsonResponse
    {
        $offer = $deliveryRequest->offers()->where('user_id', $request->user()->id)->with(['rounds', 'driver'])->first();

        return response()->json(['offer' => $offer ? new OfferResource($offer) : null]);
    }

    public function reject(RejectOfferRequest $request, Offer $offer): JsonResponse
    {
        $this->authorize('reject', $offer);

        try {
            $offer = $this->offerService->reject($offer, $request->validated('rejection_reason'));
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Offre rejetée',
            'offer' => new OfferResource($offer),
        ]);
    }

    public function withdraw(Request $request, Offer $offer): JsonResponse
    {
        $this->authorize('withdraw', $offer);

        try {
            $offer = $this->offerService->withdraw($offer);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Offre retirée',
            'offer' => new OfferResource($offer),
        ]);
    }
}
