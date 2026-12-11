<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\MenuItemController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PdfController;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Controllers\Api\RestaurantController;
use App\Http\Controllers\Api\RestaurantTableController;
use App\Http\Controllers\Api\ServiceCallController;
use App\Http\Controllers\Api\StatsController;
use App\Http\Controllers\Api\TableQrCodeController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:login')
    ->name('login');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/logout-all', [AuthController::class, 'logoutAll'])->name('logout-all');
    Route::get('/me', [AuthController::class, 'me'])->name('me');
    Route::put('/me/password', [AuthController::class, 'updatePassword'])
        ->middleware('throttle:5,1')
        ->name('me.password');
    Route::post('/me/photo', [AuthController::class, 'updatePhoto'])->name('me.photo.update');
    Route::delete('/me/photo', [AuthController::class, 'deletePhoto'])->name('me.photo.destroy');

    Route::get('/restaurant', [RestaurantController::class, 'show'])->name('restaurant.show');

    Route::get('/admin/ping', fn () => response()->json(['message' => 'pong']))
        ->middleware('role:admin')
        ->name('admin.ping');

    Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::get('/categories/{category}', [CategoryController::class, 'show'])->name('categories.show');
    Route::get('/menu-items', [MenuItemController::class, 'index'])->name('menu-items.index');
    Route::get('/menu-items/{menu_item}', [MenuItemController::class, 'show'])->name('menu-items.show');
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::patch('/orders/{order}/status', [OrderController::class, 'updateStatus'])
        ->name('orders.status');
    Route::post('/orders/{order}/payments', [PaymentController::class, 'store'])
        ->middleware('role:caissier,admin')
        ->name('orders.payments.store');
    Route::get('/orders/{order}/receipt', [PdfController::class, 'receipt'])
        ->middleware('role:caissier,admin,serveur')
        ->name('orders.receipt');
    Route::get('/orders/{order}/invoice', [PdfController::class, 'invoice'])
        ->middleware('role:caissier,admin,serveur')
        ->name('orders.invoice');
    Route::get('/reports/daily', [PdfController::class, 'daily'])
        ->middleware('role:admin')
        ->name('reports.daily');
    Route::get('/reports/cash', [PdfController::class, 'cash'])
        ->middleware('role:caissier,admin')
        ->name('reports.cash');
    Route::middleware('role:caissier,admin')->group(function (): void {
        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::get('/payments/summary', [PaymentController::class, 'summary'])->name('payments.summary');
        Route::get('/payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
    });
    Route::get('/tables/qr-codes', [TableQrCodeController::class, 'index'])
        ->middleware('role:admin')
        ->name('tables.qr-codes');
    Route::get('/tables', [RestaurantTableController::class, 'index'])->name('tables.index');
    Route::get('/tables/{table}', [RestaurantTableController::class, 'show'])->name('tables.show');

    Route::middleware('role:serveur,caissier,admin')->group(function (): void {
        Route::get('/service-calls', [ServiceCallController::class, 'index'])->name('service-calls.index');
        Route::patch('/service-calls/{service_call}/handle', [ServiceCallController::class, 'handle'])
            ->name('service-calls.handle');
    });

    Route::middleware('role:admin')->group(function (): void {
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::match(['put', 'patch'], '/categories/{category}', [CategoryController::class, 'update'])
            ->name('categories.update');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])
            ->name('categories.destroy');

        Route::post('/menu-items', [MenuItemController::class, 'store'])->name('menu-items.store');
        Route::match(['put', 'patch'], '/menu-items/{menu_item}', [MenuItemController::class, 'update'])
            ->name('menu-items.update');
        Route::delete('/menu-items/{menu_item}', [MenuItemController::class, 'destroy'])
            ->name('menu-items.destroy');
        Route::delete('/menu-items/{menu_item}/image', [MenuItemController::class, 'destroyImage'])
            ->name('menu-items.image.destroy');
        Route::delete('/orders/{order}', [OrderController::class, 'destroy'])->name('orders.destroy');
        Route::post('/tables', [RestaurantTableController::class, 'store'])->name('tables.store');
        Route::match(['put', 'patch'], '/tables/{table}', [RestaurantTableController::class, 'update'])
            ->name('tables.update');
        Route::delete('/tables/{table}', [RestaurantTableController::class, 'destroy'])
            ->name('tables.destroy');
        Route::get('/tables/{table}/qr-code', [TableQrCodeController::class, 'show'])
            ->name('tables.qr-code.show');
        Route::post('/tables/{table}/qr-code/regenerate', [TableQrCodeController::class, 'regenerate'])
            ->name('tables.qr-code.regenerate');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
        Route::match(['put', 'patch'], '/users/{user}', [UserController::class, 'update'])
            ->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::post('/users/{user}/photo', [UserController::class, 'updatePhoto'])->name('users.photo.update');
        Route::delete('/users/{user}/photo', [UserController::class, 'deletePhoto'])->name('users.photo.destroy');
    });

    Route::middleware('role:serveur,admin')->group(function (): void {
        Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
        Route::match(['put', 'patch'], '/orders/{order}', [OrderController::class, 'update'])
            ->name('orders.update');

        Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
        Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
        Route::get('/reservations/{reservation}', [ReservationController::class, 'show'])->name('reservations.show');
        Route::patch('/reservations/{reservation}/confirm', [ReservationController::class, 'confirm'])
            ->name('reservations.confirm');
        Route::patch('/reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])
            ->name('reservations.cancel');
        Route::patch('/reservations/{reservation}/honor', [ReservationController::class, 'honor'])
            ->name('reservations.honor');
    });

    Route::patch('/menu-items/{menu_item}/availability', [MenuItemController::class, 'updateAvailability'])
        ->middleware('role:admin,cuisinier')
        ->name('menu-items.availability');

    Route::middleware('role:admin')
        ->prefix('stats')
        ->name('stats.')
        ->group(function (): void {
            Route::get('/summary', [StatsController::class, 'summary'])->name('summary');
            Route::get('/sales-by-day', [StatsController::class, 'salesByDay'])->name('sales-by-day');
            Route::get('/sales-by-hour', [StatsController::class, 'salesByHour'])->name('sales-by-hour');
            Route::get('/top-items', [StatsController::class, 'topItems'])->name('top-items');
            Route::get('/kitchen', [StatsController::class, 'kitchen'])->name('kitchen');
            Route::get('/servers', [StatsController::class, 'servers'])->name('servers');
        });
});
