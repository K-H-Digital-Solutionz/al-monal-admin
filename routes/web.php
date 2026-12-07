<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\CityController;
use App\Http\Controllers\Admin\RiderController;
use App\Http\Controllers\Admin\AdminUserController;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/storage/payment_slips/{filename}', function (string $filename) {
    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    $path = 'payment_slips/' . $filename;
    abort_unless($disk->exists($path), 404);

    return $disk->response($path);
})->where('filename', '[A-Za-z0-9]{40}\.(jpg|jpeg|png|gif|bmp|webp)');

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view,orders.view,riders.view')
        ->name('dashboard');

    // Cities
    Route::middleware('permission:cities.manage')->group(function () {
        Route::get('/cities', [CityController::class, 'index'])->name('cities.index');
        Route::get('/cities/create', [CityController::class, 'create'])->name('cities.create');
        Route::post('/cities', [CityController::class, 'store'])->name('cities.store');
        Route::get('/cities/{city}/edit', [CityController::class, 'edit'])->name('cities.edit');
        Route::put('/cities/{city}', [CityController::class, 'update'])->name('cities.update');
        Route::delete('/cities/{city}', [CityController::class, 'destroy'])->name('cities.destroy');
        Route::post('/cities/{city}/toggle', [CityController::class, 'toggle'])->name('cities.toggle');
    });

    // Orders — static paths FIRST
    Route::middleware('permission:orders.manage')->group(function () {
        Route::get('/orders/create', [OrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
        Route::post('/orders/resolve-maps-link', [OrderController::class, 'resolveMapsLink'])->name('orders.resolveMaps');
    });
    Route::middleware('permission:reports.view,orders.manage')->group(function () {
        Route::get('/orders/export', [OrderController::class, 'export'])->name('orders.export');
        Route::get('/orders/export-customers', [OrderController::class, 'exportCustomers'])->name('orders.exportCustomers');
        Route::get('/riders/export', [RiderController::class, 'export'])->name('riders.export');
    });
    Route::middleware('permission:orders.view,orders.manage')->group(function () {
        Route::get('/online-payments', [OrderController::class, 'onlinePayments'])->name('payments.online');
        Route::get('/orders/daily-history', [OrderController::class, 'dailyHistory'])->name('orders.dailyHistory');
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    });
    Route::middleware('permission:orders.manage')->group(function () {
        Route::get('/orders/{order}/edit', [OrderController::class, 'edit'])->name('orders.edit');
        Route::put('/orders/{order}', [OrderController::class, 'update'])->name('orders.update.put');
        Route::post('/orders/{order}/update', [OrderController::class, 'update'])->name('orders.update');
        Route::delete('/online-payments/{order}', [OrderController::class, 'destroyOnlinePayment'])->name('payments.online.destroy');
        Route::delete('/orders/{order}', [OrderController::class, 'destroy'])->name('orders.destroy');
        Route::post('/orders/{order}/assign', [OrderController::class, 'assignRider'])->name('orders.assign');
        Route::post('/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.status');
        Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    });

    // Riders — static first
    Route::middleware('permission:riders.manage')->group(function () {
        Route::get('/riders/create', [RiderController::class, 'create'])->name('riders.create');
        Route::post('/riders', [RiderController::class, 'store'])->name('riders.store');
    });
    Route::middleware('permission:riders.view,riders.manage')->group(function () {
        Route::get('/riders', [RiderController::class, 'index'])->name('riders.index');
        Route::get('/riders/{rider}/history', [RiderController::class, 'history'])->withTrashed()->name('riders.history');
        Route::get('/riders/{rider}/location-logs', [RiderController::class, 'locationLogs'])->name('riders.locationLogs');
        Route::get('/riders/{rider}/activity-logs', [RiderController::class, 'activityLogs'])->name('riders.activityLogs');
    });
    Route::middleware('permission:riders.manage')->group(function () {
        Route::get('/riders/{rider}/edit', [RiderController::class, 'edit'])->name('riders.edit');
        Route::put('/riders/{rider}', [RiderController::class, 'update'])->name('riders.update');
        Route::delete('/riders/{rider}', [RiderController::class, 'destroy'])->name('riders.destroy');
        Route::post('/riders/{rider}/toggle', [RiderController::class, 'toggleStatus'])->name('riders.toggle');
    });
    Route::middleware('permission:riders.settle,riders.manage')->group(function () {
        Route::post('/riders/{rider}/settle-cash', [RiderController::class, 'settleCash'])->withTrashed()->name('riders.settle');
        Route::delete('/cash-settlements/{settlement}', [RiderController::class, 'destroySettlement'])->name('riders.settlements.destroy');
        Route::get('/cash-settlements', [RiderController::class, 'settlements'])->name('riders.settlements');
    });

    Route::middleware('permission:admins.manage')->group(function () {
        Route::get('/admins', [AdminUserController::class, 'index'])->name('admins.index');
        Route::get('/admins/create', [AdminUserController::class, 'create'])->name('admins.create');
        Route::post('/admins', [AdminUserController::class, 'store'])->name('admins.store');
        Route::get('/admins/{admin}/edit', [AdminUserController::class, 'edit'])->name('admins.edit');
        Route::put('/admins/{admin}', [AdminUserController::class, 'update'])->name('admins.update');
        Route::delete('/admins/{admin}', [AdminUserController::class, 'destroy'])->name('admins.destroy');
    });

    Route::get('/password', [AdminUserController::class, 'passwordForm'])->name('password.form');
    Route::post('/password', [AdminUserController::class, 'passwordUpdate'])->name('password.update');
});
/*
|--------------------------------------------------------------------------
| Breeze Auth Routes
|--------------------------------------------------------------------------
| After running: php artisan breeze:install blade
| Uncomment the line below
*/
require __DIR__.'/auth.php';
