<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\OutputController;
use App\Http\Controllers\StudioController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'show'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
Route::post('/setup', [AuthController::class, 'setup'])->middleware('throttle:6,1');
Route::get('/output/{token}', [OutputController::class, 'show'])->where('token', '[a-zA-Z0-9]{64}')->name('output');
Route::get('/output/{token}/state', [OutputController::class, 'state'])->where('token', '[a-zA-Z0-9]{64}')->name('output.state');
Route::middleware('auth')->group(function () {
    Route::get('/', [StudioController::class, 'index'])->name('studio');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/studio/items', [StudioController::class, 'store']);
    Route::put('/studio/items/{item}', [StudioController::class, 'update']);
    Route::delete('/studio/items/{item}', [StudioController::class, 'destroy']);
    Route::post('/studio/logos', [StudioController::class, 'upload']);
    Route::post('/studio/live', [StudioController::class, 'publish']);
    Route::delete('/studio/live', [StudioController::class, 'clear']);
    Route::put('/studio/branding', [StudioController::class, 'branding']);
    Route::post('/studio/output/regenerate', [StudioController::class, 'regenerate'])->middleware('throttle:10,1');
});
