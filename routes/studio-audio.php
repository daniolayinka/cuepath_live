<?php

use App\Http\Controllers\StudioAudioController;
use App\Http\Middleware\EnsureCustomerOnboarding;
use App\Http\Middleware\EnsurePlanAccess;
use Illuminate\Support\Facades\Route;

Route::prefix('studio/audio')->middleware(['auth', EnsureCustomerOnboarding::class, EnsurePlanAccess::class])->group(function () {
    Route::patch('/', [StudioAudioController::class, 'settings']);
    Route::post('/main', [StudioAudioController::class, 'start'])->middleware('throttle:12,1');
    Route::post('/main/confirm', [StudioAudioController::class, 'confirm'])->middleware('throttle:12,1');
    Route::patch('/main', [StudioAudioController::class, 'heartbeat'])->middleware('throttle:12,1');
    Route::delete('/main', [StudioAudioController::class, 'stop']);
    Route::post('/clip-state', [StudioAudioController::class, 'observe'])->middleware('throttle:120,1');
});
Route::get('/output/{token}/audio', [StudioAudioController::class, 'output'])->where('token', '[a-zA-Z0-9]{64}')->middleware('throttle:120,1');
