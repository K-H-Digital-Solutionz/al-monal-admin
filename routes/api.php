<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\OrderController;

Route::post('/login', [AuthController::class, 'login']);

Route::middleware(['auth:sanctum', 'rider'])->group(function () {

    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/rider/status', [AuthController::class, 'updateStatus']);
    Route::post('/rider/location', [AuthController::class, 'updateLocation']);
    Route::get('/rider/history', [OrderController::class, 'myHistory']);

    // Available jobs (self-select) — must be before {id} routes
    Route::get('/orders/available', [OrderController::class, 'available']);
    Route::get('/orders/completed-by-date', [OrderController::class, 'completedByDate']);
    Route::post('/orders/{id}/accept', [OrderController::class, 'accept']);
    Route::post('/orders/{id}/collect-cod', [OrderController::class, 'collectCod']);
    Route::post('/orders/{id}/cancel', [OrderController::class, 'cancel']);
    Route::post('/orders/{id}/update', [OrderController::class, 'riderUpdate']);
    Route::post('/orders/{id}/mark-online', [OrderController::class, 'markOnline']);

    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{id}', [OrderController::class, 'show']);
    Route::post('/orders/{id}/pickup', [OrderController::class, 'confirmPickup']);
    Route::post('/orders/{id}/in-transit', [OrderController::class, 'markInTransit']);
    Route::post('/orders/{id}/delivery', [OrderController::class, 'confirmDelivery']);
    Route::post('/orders/{id}/complete', [OrderController::class, 'complete']);
});
