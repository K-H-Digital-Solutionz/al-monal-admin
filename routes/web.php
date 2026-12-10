<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\CityController;
use App\Http\Controllers\Admin\RiderController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\ReportController;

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

    Route::get('/', [DashboardController::class, 'home'])->name('home');

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard');

    Route::middleware('permission:cities.view')->get('/cities', [CityController::class, 'index'])->name('cities.index');
    Route::middleware('permission:cities.create')->group(function () {
        Route::get('/cities/create', [CityController::class, 'create'])->name('cities.create');
        Route::post('/cities', [CityController::class, 'store'])->name('cities.store');
    });
    Route::middleware('permission:cities.edit')->group(function () {
        Route::get('/cities/{city}/edit', [CityController::class, 'edit'])->name('cities.edit');
        Route::put('/cities/{city}', [CityController::class, 'update'])->name('cities.update');
        Route::post('/cities/{city}/toggle', [CityController::class, 'toggle'])->name('cities.toggle');
    });
    Route::middleware('permission:cities.delete')->delete('/cities/{city}', [CityController::class, 'destroy'])->name('cities.destroy');

    Route::middleware('permission:orders.create')->group(function () {
        Route::get('/orders/create', [OrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
    });
    Route::middleware('permission:orders.create,orders.edit')->post('/orders/resolve-maps-link', [OrderController::class, 'resolveMapsLink'])->name('orders.resolveMaps');
    Route::middleware('permission:orders.history')->get('/orders/daily-history', [OrderController::class, 'dailyHistory'])->name('orders.dailyHistory');

    Route::middleware('permission:reports.access')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports');
        Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show');
        Route::get('/reports/{report}/{format}', [ReportController::class, 'download'])
            ->whereIn('format', ['pdf', 'xlsx'])->name('reports.download');
    });
    Route::middleware('permission:reports.orders')->get('/orders/export', [OrderController::class, 'export'])->name('orders.export');
    Route::middleware('permission:reports.customers')->get('/orders/export-customers', [OrderController::class, 'exportCustomers'])->name('orders.exportCustomers');
    Route::middleware('permission:reports.riders')->get('/riders/export', [RiderController::class, 'export'])->name('riders.export');

    Route::middleware('permission:orders.view')->group(function () {
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    });
    Route::middleware('permission:orders.edit')->group(function () {
        Route::get('/orders/{order}/edit', [OrderController::class, 'edit'])->name('orders.edit');
        Route::put('/orders/{order}', [OrderController::class, 'update'])->name('orders.update.put');
        Route::post('/orders/{order}/update', [OrderController::class, 'update'])->name('orders.update');
    });
    Route::middleware('permission:orders.delete')->delete('/orders/{order}', [OrderController::class, 'destroy'])->name('orders.destroy');
    Route::middleware('permission:orders.assign')->post('/orders/{order}/assign', [OrderController::class, 'assignRider'])->name('orders.assign');
    Route::middleware('permission:orders.status')->post('/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.status');
    Route::middleware('permission:orders.cancel')->post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');

    Route::middleware('permission:payments.view')->get('/online-payments', [OrderController::class, 'onlinePayments'])->name('payments.online');
    Route::middleware('permission:payments.delete')->delete('/online-payments/{order}', [OrderController::class, 'destroyOnlinePayment'])->name('payments.online.destroy');

    Route::middleware('permission:riders.view')->get('/riders', [RiderController::class, 'index'])->name('riders.index');
    Route::middleware('permission:riders.create')->group(function () {
        Route::get('/riders/create', [RiderController::class, 'create'])->name('riders.create');
        Route::post('/riders', [RiderController::class, 'store'])->name('riders.store');
    });
    Route::middleware('permission:riders.edit')->group(function () {
        Route::get('/riders/{rider}/edit', [RiderController::class, 'edit'])->name('riders.edit');
        Route::put('/riders/{rider}', [RiderController::class, 'update'])->name('riders.update');
        Route::post('/riders/{rider}/toggle', [RiderController::class, 'toggleStatus'])->name('riders.toggle');
    });
    Route::middleware('permission:riders.delete')->delete('/riders/{rider}', [RiderController::class, 'destroy'])->name('riders.destroy');
    Route::middleware('permission:riders.location')->get('/riders/{rider}/location-logs', [RiderController::class, 'locationLogs'])->name('riders.locationLogs');
    Route::middleware('permission:riders.activity')->get('/riders/{rider}/activity-logs', [RiderController::class, 'activityLogs'])->name('riders.activityLogs');
    Route::middleware('permission:riders.history,cod.view')->get('/riders/{rider}/history', [RiderController::class, 'history'])->withTrashed()->name('riders.history');

    Route::middleware('permission:cod.view')->get('/cash-settlements', [RiderController::class, 'settlements'])->name('riders.settlements');
    Route::middleware('permission:cod.collect')->post('/riders/{rider}/settle-cash', [RiderController::class, 'settleCash'])->withTrashed()->name('riders.settle');
    Route::middleware('permission:cod.delete')->delete('/cash-settlements/{settlement}', [RiderController::class, 'destroySettlement'])->name('riders.settlements.destroy');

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
