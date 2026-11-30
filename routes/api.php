<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\MenuItemController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1')
    ->name('login');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/me', [AuthController::class, 'me'])->name('me');

    Route::get('/admin/ping', fn () => response()->json(['message' => 'pong']))
        ->middleware('role:admin')
        ->name('admin.ping');

    Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::get('/categories/{category}', [CategoryController::class, 'show'])->name('categories.show');
    Route::get('/menu-items', [MenuItemController::class, 'index'])->name('menu-items.index');
    Route::get('/menu-items/{menu_item}', [MenuItemController::class, 'show'])->name('menu-items.show');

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
    });

    Route::patch('/menu-items/{menu_item}/availability', [MenuItemController::class, 'updateAvailability'])
        ->middleware('role:admin,cuisinier')
        ->name('menu-items.availability');
});
