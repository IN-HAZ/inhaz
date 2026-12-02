<?php

use App\Http\Controllers\Api\V1\ComplaintController;
use App\Http\Controllers\DocumentController;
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
