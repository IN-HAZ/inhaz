<?php

use App\Enums\TripStatus;
use App\Http\Controllers\Api\V1\ComplaintController;
use App\Http\Controllers\DocumentController;
use App\Models\Trip;
use App\Services\ReceiptBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/documents/{document}/view', [DocumentController::class, 'show'])
    ->name('documents.view')
    ->middleware('auth:sanctum');

// US-703 — dispute photos for the admin back-office (session auth).
Route::get('/complaints/{complaint}/photos/{index}', [ComplaintController::class, 'photo'])
    ->whereNumber('index')
    ->name('complaints.photo')
    ->middleware('auth:sanctum');

// US-601 — printable receipt behind a temporary signed URL (shareable, no login).
Route::get('/receipts/{trip}', function (Trip $trip, Request $request) {
    $lang = in_array($request->query('lang'), ['fr', 'ar', 'en'], true) ? $request->query('lang') : 'fr';
    app()->setLocale($lang);
    abort_unless($trip->status === TripStatus::Delivered, 404);

    return view('receipts.show', ['r' => app(ReceiptBuilder::class)->build($trip, $lang)]);
})->name('receipts.show')->middleware('signed');
