<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Http\Request;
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
});

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
