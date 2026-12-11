<?php

use App\Http\Controllers\TableOrderingController;
use App\Http\Controllers\TableReservationController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'accueil')->name('accueil');

Route::prefix('t/{table:qr_token}')->name('qr.')->group(function (): void {
    Route::get('/', [TableOrderingController::class, 'show'])->name('show');
    Route::post('/panier', [TableOrderingController::class, 'updateCart'])
        ->middleware('throttle:table-qr-cart')
        ->name('cart.update');

    Route::middleware('throttle:table-qr')->group(function (): void {
        Route::post('/commandes', [TableOrderingController::class, 'storeOrder'])->name('orders.store');
        Route::post('/appels', [TableOrderingController::class, 'storeServiceCall'])->name('calls.store');
        Route::post('/reservations', [TableReservationController::class, 'store'])->name('reservations.store');
    });
});
