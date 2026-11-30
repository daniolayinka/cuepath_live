<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BibleController;
use App\Http\Controllers\OutputController;
use App\Http\Controllers\ProjectorController;
use App\Http\Controllers\StudioController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'show'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
Route::post('/setup', [AuthController::class, 'setup'])->middleware('throttle:6,1');
Route::get('/output/{token}', [OutputController::class, 'show'])->where('token', '[a-zA-Z0-9]{64}')->name('output');
Route::get('/projector/{token}', [ProjectorController::class, 'show'])->where('token', '[a-zA-Z0-9]{64}')->name('projector');
Route::get('/output/{token}/state', [OutputController::class, 'state'])->where('token', '[a-zA-Z0-9]{64}')->name('output.state');
Route::middleware('auth')->group(function () {
    Route::prefix('studio/bible')->middleware('throttle:120,1')->group(function () {
        Route::get('/translations', [BibleController::class, 'translations']);
        Route::get('/books', [BibleController::class, 'books']);
        Route::get('/chapter', [BibleController::class, 'chapter']);
        Route::post('/preview', [BibleController::class, 'preview']);
        Route::post('/live', [BibleController::class, 'publish']);
    });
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
