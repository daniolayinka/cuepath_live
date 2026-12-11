<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BibleController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\CompanionController;
use App\Http\Controllers\CustomerAuthController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\OutputController;
use App\Http\Controllers\ProjectorController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\SongImportController;
use App\Http\Controllers\StudioController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TickerController;
use App\Http\Controllers\TranscriptController;
use App\Http\Middleware\EnsureCustomerOnboarding;
use App\Http\Middleware\EnsurePlanAccess;
use Illuminate\Support\Facades\Route;

Route::get('/features', [PublicSiteController::class, 'show'])->name('public.features');
Route::domain(parse_url(config('customer.public_url'), PHP_URL_HOST))->get('/', [PublicSiteController::class, 'show'])->name('public.home');
Route::domain('www.'.parse_url(config('customer.public_url'), PHP_URL_HOST))->get('/', fn () => redirect()->away(config('customer.public_url')));

Route::get('/join/{token}', [TeamController::class, 'show'])->where('token', '[a-zA-Z0-9]{64}')->name('team.join');
Route::post('/join/{token}', [TeamController::class, 'accept'])->where('token', '[a-zA-Z0-9]{64}')->middleware('throttle:6,1');
Route::get('/login', [AuthController::class, 'show'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
Route::post('/setup', [AuthController::class, 'setup'])->middleware('throttle:6,1');
Route::middleware('guest')->group(function () {
    Route::get('/register', [CustomerAuthController::class, 'registerForm'])->name('register');
    Route::post('/register', [CustomerAuthController::class, 'register'])->middleware('throttle:6,1');
    Route::get('/forgot-password', [CustomerAuthController::class, 'forgotForm'])->name('password.request');
    Route::post('/forgot-password', [CustomerAuthController::class, 'forgot'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [CustomerAuthController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [CustomerAuthController::class, 'reset'])->middleware('throttle:6,1')->name('password.update');
    Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->middleware('throttle:10,1')->name('google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->middleware('throttle:10,1')->name('google.callback');
});
Route::middleware('auth')->group(function () {
    Route::get('/verify-email', [CustomerAuthController::class, 'verification'])->name('verification.notice');
    Route::get('/verify-email/{id}/{hash}', [CustomerAuthController::class, 'verify'])->middleware(['signed:relative', 'throttle:verification-links'])->name('verification.verify');
    Route::post('/email/verification-notification', [CustomerAuthController::class, 'resend'])->middleware('throttle:verification-emails')->name('verification.send');
    Route::get('/onboarding', [CustomerAuthController::class, 'onboarding'])->middleware('verified')->name('onboarding');
    Route::post('/onboarding', [CustomerAuthController::class, 'complete'])->middleware(['verified', 'throttle:6,1']);
});
Route::get('/pricing', [BillingController::class, 'pricing'])->name('pricing');
Route::post('/webhooks/squad', [BillingController::class, 'webhook'])->middleware('throttle:120,1')->name('squad.webhook');
Route::middleware(['auth', EnsureCustomerOnboarding::class])->group(function () {
    Route::get('/billing', [BillingController::class, 'show'])->name('billing');
    Route::post('/billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:4,1')->name('billing.checkout');
    Route::get('/billing/return/{reference}', [BillingController::class, 'returned'])->where('reference', '[a-zA-Z0-9]{24,80}')->middleware('throttle:20,1')->name('billing.return');
});
Route::get('/output/{token}', [OutputController::class, 'show'])->where('token', '[a-zA-Z0-9]{64}')->name('output');
Route::get('/projector/{token}', [ProjectorController::class, 'show'])->where('token', '[a-zA-Z0-9]{64}')->name('projector');
Route::get('/output/{token}/state', [OutputController::class, 'state'])->where('token', '[a-zA-Z0-9]{64}')->name('output.state');
Route::get('/output/{token}/media/{mediaAsset}', [MediaController::class, 'output'])->where('token', '[a-zA-Z0-9]{64}')->name('output.media');
Route::middleware(['auth', EnsureCustomerOnboarding::class, EnsurePlanAccess::class])->group(function () {
    Route::get('/companion', [CompanionController::class, 'show'])->name('companion');
    Route::prefix('studio/companion')->group(function () {
        Route::get('/state', [CompanionController::class, 'state']);
        Route::post('/code', [CompanionController::class, 'code'])->middleware('throttle:6,1');
        Route::post('/pair', [CompanionController::class, 'pair'])->middleware('throttle:6,1');
        Route::delete('/pair', [CompanionController::class, 'disconnect']);
        Route::delete('/pair/{pairing}', [CompanionController::class, 'revoke'])->whereUuid('pairing');
        Route::post('/control', [CompanionController::class, 'control'])->middleware('throttle:180,1');
    });
    Route::post('/studio/documents', [DocumentController::class, 'store'])->middleware('throttle:6,1');
    Route::patch('/studio/documents/{mediaAsset}/size', [DocumentController::class, 'resize']);
    Route::get('/studio/songs/import', [SongImportController::class, 'show'])->name('songs.import');
    Route::post('/studio/songs/import/preview', [SongImportController::class, 'preview']);
    Route::post('/studio/songs/import', [SongImportController::class, 'store'])->middleware('throttle:30,1');
    Route::get('/studio/team', [TeamController::class, 'index']);
    Route::post('/studio/team/invitations', [TeamController::class, 'invite'])->middleware('throttle:20,1');
    Route::delete('/studio/team/invitations/{invitation}', [TeamController::class, 'cancel']);
    Route::patch('/studio/team/members/{member}', [TeamController::class, 'member']);
    Route::put('/studio/items/{item}/bookmark', [StudioController::class, 'bookmark']);
    Route::get('/studio/library', [StudioController::class, 'library']);
    Route::prefix('studio/ticker')->group(function () {
        Route::get('/groups', [TickerController::class, 'index']);
        Route::post('/groups', [TickerController::class, 'store']);
        Route::patch('/groups/{tickerGroup}/content', [TickerController::class, 'updateContent']);
        Route::patch('/groups/{tickerGroup}/appearance', [TickerController::class, 'updateAppearance']);
        Route::put('/groups/{tickerGroup}', [TickerController::class, 'update']);
        Route::delete('/groups/{tickerGroup}', [TickerController::class, 'destroy']);
        Route::post('/live', [TickerController::class, 'publish']);
        Route::patch('/live', [TickerController::class, 'control']);
        Route::delete('/live', [TickerController::class, 'stop']);
    });
    Route::prefix('studio/media')->group(function () {
        Route::get('/', [MediaController::class, 'index']);
        Route::post('/groups', [MediaController::class, 'createGroup']);
        Route::patch('/groups/{mediaGroup}', [MediaController::class, 'renameGroup']);
        Route::delete('/groups/{mediaGroup}', [MediaController::class, 'deleteGroup']);
        Route::patch('/assets/{mediaAsset}/group', [MediaController::class, 'move']);
        Route::patch('/assets/{mediaAsset}', [MediaController::class, 'renameAsset']);
        Route::post('/assets', [MediaController::class, 'store']);
        Route::post('/slideshows', [MediaController::class, 'saveSlideshow']);
        Route::put('/slideshows/{mediaAsset}', [MediaController::class, 'saveSlideshow']);
        Route::post('/prepare', [MediaController::class, 'prepare']);
        Route::post('/uploads', [MediaController::class, 'prepareUpload'])->middleware('throttle:30,1');
        Route::post('/assets/{mediaAsset}/resume', [MediaController::class, 'resumeUpload'])->middleware('throttle:30,1');
        Route::post('/assets/{mediaAsset}/complete', [MediaController::class, 'completeUpload']);
        Route::patch('/assets/{mediaAsset}/metadata', [MediaController::class, 'metadata']);
        Route::get('/assets/{mediaAsset}/file', [MediaController::class, 'preview']);
        Route::delete('/assets/{mediaAsset}', [MediaController::class, 'destroy']);
        Route::post('/live', [MediaController::class, 'publish']);
        Route::patch('/live', [MediaController::class, 'control']);
        Route::delete('/live', [MediaController::class, 'stop']);
    });
    Route::prefix('studio/transcribe')->group(function () {
        Route::get('/groups', [TranscriptController::class, 'index']);
        Route::post('/groups', [TranscriptController::class, 'store']);
        Route::patch('/groups/{transcriptGroup}', [TranscriptController::class, 'update']);
        Route::delete('/groups/{transcriptGroup}', [TranscriptController::class, 'destroy']);
        Route::post('/groups/{transcriptGroup}/capture', [TranscriptController::class, 'capture']);
        Route::delete('/groups/{transcriptGroup}/capture', [TranscriptController::class, 'release']);
        Route::post('/groups/{transcriptGroup}/entries', [TranscriptController::class, 'append']);
        Route::post('/entries/{transcriptEntry}/merge', [TranscriptController::class, 'merge']);
        Route::post('/entries/{transcriptEntry}/live', [TranscriptController::class, 'publish']);
        Route::patch('/entries/{transcriptEntry}', [TranscriptController::class, 'edit']);
        Route::delete('/entries/{transcriptEntry}', [TranscriptController::class, 'remove']);
    });
    Route::prefix('studio/bible')->middleware('throttle:120,1')->group(function () {
        Route::get('/translations', [BibleController::class, 'translations']);
        Route::get('/books', [BibleController::class, 'books']);
        Route::get('/chapter', [BibleController::class, 'chapter']);
        Route::post('/preview', [BibleController::class, 'preview']);
        Route::post('/live', [BibleController::class, 'publish']);
    });
    Route::get('/', [StudioController::class, 'index'])->name('studio');
    Route::post('/studio/items', [StudioController::class, 'store']);
    Route::put('/studio/items/{item}', [StudioController::class, 'update']);
    Route::patch('/studio/items/{item}/group-content', [StudioController::class, 'updateGroupContent']);
    Route::patch('/studio/items/{item}/appearance', [StudioController::class, 'updateAppearance']);
    Route::patch('/studio/items/{item}/content', [StudioController::class, 'updateSongContent']);
    Route::delete('/studio/items/{item}', [StudioController::class, 'destroy']);
    Route::post('/studio/logos', [StudioController::class, 'upload']);
    Route::post('/studio/live', [StudioController::class, 'publish']);
    Route::delete('/studio/live', [StudioController::class, 'clear']);
    Route::put('/studio/branding', [StudioController::class, 'branding']);
    Route::post('/studio/output/regenerate', [StudioController::class, 'regenerate'])->middleware('throttle:10,1');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
