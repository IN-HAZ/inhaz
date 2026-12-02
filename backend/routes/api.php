<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ComplaintController;
use App\Http\Controllers\Api\V1\ContentController;
use App\Http\Controllers\Api\V1\DeliveryRequestController;
use App\Http\Controllers\Api\V1\DriverController;
use App\Http\Controllers\Api\V1\DriverLedgerController;
use App\Http\Controllers\Api\V1\DriverPublicProfileController;
use App\Http\Controllers\Api\V1\DriverVerificationController;
use App\Http\Controllers\Api\V1\MessageController;
use App\Http\Controllers\Api\V1\NearbyDriverController;
use App\Http\Controllers\Api\V1\OfferController;
use App\Http\Controllers\Api\V1\RequestPhotoController;
use App\Http\Controllers\Api\V1\SavedAddressController;
use App\Http\Controllers\Api\V1\TripController;
use App\Http\Controllers\DocumentController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // EPIC-09 — public content (legal pages, FAQ).
    Route::get('/content/{slug}', [ContentController::class, 'page'])->whereIn('slug', ['privacy', 'terms', 'about']);
    Route::get('/faq', [ContentController::class, 'faq']);

    Route::get('/health', function () {
        return response()->json([
            'status' => 'ok',
            'timestamp' => now()->toIso8601String(),
        ]);
    });

    // Public endpoints (login flow) — no authentication required.
    Route::prefix('auth')->group(function () {
        Route::post('/send-otp', [AuthController::class, 'sendOtp']);
        Route::post('/verify-otp', [AuthController::class, 'verifyOtp']);

        Route::middleware(['auth:sanctum', 'active'])->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::post('/switch-role', [AuthController::class, 'switchRole']);
        });
    });

    Route::get('/me', [AuthController::class, 'me'])->middleware(['auth:sanctum', 'active']);
    Route::put('/me', [AuthController::class, 'updateProfile'])->middleware(['auth:sanctum', 'active']);

    Route::prefix('driver')->middleware(['auth:sanctum', 'active'])->group(function () {
        Route::post('/apply', [DriverController::class, 'apply']);

        // Onboarding: the applicant is still role=client until the admin
        // approves. Only a driver_profile (any status) is required here.
        Route::middleware('has-driver-profile')->group(function () {
            Route::get('/profile', [DriverController::class, 'profile']);
            Route::post('/documents', [DriverController::class, 'storeDocument']);
            Route::get('/documents', [DriverController::class, 'listDocuments']);
            Route::get('/documents/{document}/view', [DocumentController::class, 'show']);
            Route::post('/vehicle', [DriverController::class, 'storeVehicle']);
            Route::get('/dashboard-summary', [DriverController::class, 'dashboardSummary']);
            Route::get('/ledger', DriverLedgerController::class);
            Route::post('/toggle-online', [DriverController::class, 'toggleOnline']);
            // ~1 ping / 5s expected (spec 01 §2.3); allow bursts, block floods.
            Route::post('/location', [DriverController::class, 'updateLocation'])->middleware('throttle:30,1');
        });
    });

    Route::prefix('requests')->middleware(['auth:sanctum', 'active'])->group(function () {
        Route::get('/browse', [DeliveryRequestController::class, 'browse']);
        // Any driver applicant (pending included, read-only markers — mobile Q4).
        Route::get('/nearby', [DeliveryRequestController::class, 'nearby'])->middleware('has-driver-profile');

        Route::get('/', [DeliveryRequestController::class, 'index']);
        Route::post('/', [DeliveryRequestController::class, 'store']);
        Route::get('/{deliveryRequest}', [DeliveryRequestController::class, 'show']);
        Route::put('/{deliveryRequest}', [DeliveryRequestController::class, 'update']);
        Route::patch('/{deliveryRequest}', [DeliveryRequestController::class, 'patchStep']);
        Route::delete('/{deliveryRequest}', [DeliveryRequestController::class, 'destroy']);
        Route::post('/{deliveryRequest}/publish', [DeliveryRequestController::class, 'publish']);
        Route::post('/{deliveryRequest}/cancel', [DeliveryRequestController::class, 'cancel']);

        Route::post('/{deliveryRequest}/photos/presigned-urls', [RequestPhotoController::class, 'presignedUrls']);
        Route::post('/{deliveryRequest}/photos/confirm', [RequestPhotoController::class, 'confirm']);
        Route::post('/{deliveryRequest}/photos', [RequestPhotoController::class, 'store']);
        Route::get('/{deliveryRequest}/photos', [RequestPhotoController::class, 'index']);

        // Spec 01 §4.3: bidding endpoints are throttled against scripted bidding.
        Route::post('/{deliveryRequest}/offers', [OfferController::class, 'store'])->middleware('throttle:20,1');
        Route::get('/{deliveryRequest}/offers', [OfferController::class, 'index']);
        Route::get('/{deliveryRequest}/my-offer', [OfferController::class, 'mine']);
        Route::get('/{deliveryRequest}/price-estimate', [DeliveryRequestController::class, 'priceEstimate']);
    });

    Route::post('/offers/{offer}/accept', [OfferController::class, 'accept'])->middleware(['auth:sanctum', 'active']);
    Route::post('/offers/{offer}/counter', [OfferController::class, 'counter'])->middleware(['auth:sanctum', 'active', 'throttle:20,1']);
    Route::post('/offers/{offer}/reject', [OfferController::class, 'reject'])->middleware(['auth:sanctum', 'active']);
    Route::post('/offers/{offer}/withdraw', [OfferController::class, 'withdraw'])->middleware(['auth:sanctum', 'active']);

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::get('/trips/{trip}', [TripController::class, 'show']);
        Route::post('/trips/{trip}/transition', [TripController::class, 'transition']);
        Route::post('/trips/{trip}/cancel', [TripController::class, 'cancel']);
        Route::get('/trips/{trip}/waypoints', [TripController::class, 'waypoints']);
        Route::post('/trips/{trip}/rate', [TripController::class, 'rate']);
        Route::get('/driver/trips', [TripController::class, 'driverTrips'])->middleware('driver');
        Route::get('/client/trips', [TripController::class, 'clientTrips']);

        Route::get('/trips/{trip}/receipt', [TripController::class, 'receipt']);

        // US-304 — address book.
        Route::apiResource('addresses', SavedAddressController::class)->except('show')->parameters(['addresses' => 'savedAddress']);

        // US-503 — trip chat.
        Route::get('/trips/{trip}/messages', [MessageController::class, 'index']);
        Route::post('/trips/{trip}/messages', [MessageController::class, 'store'])->middleware('throttle:60,1');
        Route::get('/messages/{message}/photo', [MessageController::class, 'photo'])->name('messages.photo');

        // US-603 — disputes.
        Route::post('/trips/{trip}/dispute', [ComplaintController::class, 'store'])->middleware('throttle:10,1');
        Route::get('/complaints', [ComplaintController::class, 'index']);
        Route::get('/complaints/{complaint}/photos/{index}', [ComplaintController::class, 'photo'])->whereNumber('index');

        // Client home map: online drivers around a point.
        Route::get('/drivers/nearby', NearbyDriverController::class);
        Route::get('/drivers/{user}/profile', DriverPublicProfileController::class);
    });

    Route::get('/request-photos/{photo}/view', [RequestPhotoController::class, 'show'])
        ->middleware(['auth:sanctum', 'active'])
        ->name('request-photos.view');

    Route::delete('/request-photos/{photo}', [RequestPhotoController::class, 'destroy'])
        ->middleware(['auth:sanctum', 'active']);

    Route::prefix('admin/driver')->middleware(['auth:sanctum', 'active', 'admin'])->group(function () {
        Route::get('/pending', [DriverVerificationController::class, 'listPending']);
        Route::get('/documents/pending', [DriverVerificationController::class, 'listPendingDocuments']);
        Route::post('/documents/{document}/approve', [DriverVerificationController::class, 'approveDocument']);
        Route::post('/documents/{document}/reject', [DriverVerificationController::class, 'rejectDocument']);
        Route::post('/{driverProfile}/approve', [DriverVerificationController::class, 'approveDriver']);
        Route::post('/{driverProfile}/reject', [DriverVerificationController::class, 'rejectDriver']);
    });
});
