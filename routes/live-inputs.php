<?php

use App\Http\Controllers\LiveInputController;
use App\Http\Controllers\LivePictureController;
use App\Http\Controllers\ProgrammeBufferController;
use App\Http\Middleware\EnsureCustomerOnboarding;
use App\Http\Middleware\EnsureLiveInputsEnabled;
use App\Http\Middleware\EnsurePlanAccess;
use Illuminate\Support\Facades\Route;

Route::prefix('studio/live-inputs')->middleware(['auth', EnsureCustomerOnboarding::class, EnsurePlanAccess::class, EnsureLiveInputsEnabled::class])->group(function (): void {
    Route::post('/programme-buffer', [ProgrammeBufferController::class, 'start'])->middleware('throttle:30,1');
    Route::post('/publish', [LivePictureController::class, 'begin'])->middleware('throttle:30,1');
    Route::patch('/live', [LivePictureController::class, 'settings']);
    Route::post('/live', [LivePictureController::class, 'take'])->middleware('throttle:60,1');
    Route::post('/recover', [LivePictureController::class, 'recover'])->middleware('throttle:30,1');
    Route::post('/interrupted', [LivePictureController::class, 'interrupted']);
    Route::get('/', [LiveInputController::class, 'index']);
    Route::post('/groups', [LiveInputController::class, 'createGroup']);
    Route::patch('/groups/{mediaGroup}', [LiveInputController::class, 'updateGroup'])->whereUuid('mediaGroup');
    Route::delete('/groups/{mediaGroup}', [LiveInputController::class, 'deleteGroup'])->whereUuid('mediaGroup');
    Route::post('/sources', [LiveInputController::class, 'store']);
    Route::put('/sources/{liveInput}', [LiveInputController::class, 'update'])->whereUuid('liveInput');
    Route::get('/sources/{liveInput}/invite', [LiveInputController::class, 'invite'])->whereUuid('liveInput');
    Route::get('/sources/{liveInput}/configuration', [LiveInputController::class, 'configuration'])->whereUuid('liveInput');
    Route::delete('/sources/{liveInput}', [LiveInputController::class, 'destroy'])->whereUuid('liveInput');
    Route::post('/ownership', [LiveInputController::class, 'acquire'])->middleware('throttle:30,1');
    Route::patch('/ownership', [LiveInputController::class, 'renew'])->middleware('throttle:30,1');
    Route::delete('/ownership', [LiveInputController::class, 'release']);
    Route::post('/prepare', [LiveInputController::class, 'prepare']);
    Route::delete('/prepare', [LiveInputController::class, 'unprepare']);
});

Route::get('/output/{token}/picture', [LivePictureController::class, 'output'])->where('token', '[a-zA-Z0-9]{64}')->middleware('throttle:120,1');

Route::get('/output/{token}/buffer/{run}/{file}', [ProgrammeBufferController::class, 'file'])
    ->whereUuid('run')->where(['token' => '[a-zA-Z0-9]{64}', 'file' => 'index\.m3u8|segment-[0-9]+\.ts']);
