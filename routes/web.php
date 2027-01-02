<?php

use App\Http\Controllers\AdminAutomationController;
use App\Http\Controllers\AdminCampaignController;
use App\Http\Controllers\AdminContentController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminManagementController;
use App\Http\Controllers\AdminVerificationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BibleController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\CampaignTrackingController;
use App\Http\Controllers\CompanionController;
use App\Http\Controllers\CustomerAuthController;
use App\Http\Controllers\CustomerPreferencesController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EditorialMediaController;
use App\Http\Controllers\ElasticEmailWebhookController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\JourneyHandoffController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\OutputController;
use App\Http\Controllers\ProfilePhotoController;
use App\Http\Controllers\ProgrammeRecordingController;
use App\Http\Controllers\ProgrammeStreamController;
use App\Http\Controllers\ProjectorController;
use App\Http\Controllers\PublicBlogController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\SongImportController;
use App\Http\Controllers\StaffDirectoryController;
use App\Http\Controllers\StudioController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TickerController;
use App\Http\Controllers\TranscriptController;
use App\Http\Controllers\WordSlidesController;
use App\Http\Controllers\YouTubeConnectionController;
use App\Http\Middleware\EnsureAdminSession;
use App\Http\Middleware\EnsureCustomerOnboarding;
use App\Http\Middleware\EnsurePlanAccess;
use App\Http\Middleware\EnsureStaffAccess;
use App\Http\Middleware\StudioSaveReceipt;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['auth', EnsureStaffAccess::class])->group(function (): void {
    Route::get('/verify', [AdminVerificationController::class, 'show'])->name('verify');
    Route::post('/verify/send', [AdminVerificationController::class, 'send'])->middleware('throttle:admin-code-send')->name('verify.send');
    Route::post('/verify', [AdminVerificationController::class, 'confirm'])->middleware('throttle:admin-code-confirm')->name('verify.confirm');
    Route::middleware(EnsureAdminSession::class)->group(function (): void {
        Route::middleware('can:admin.campaigns')->group(function (): void {
            Route::get('/campaigns', [AdminCampaignController::class, 'index'])->name('campaigns');
            Route::get('/campaigns/new', [AdminCampaignController::class, 'create'])->name('campaigns.create');
            Route::post('/campaigns', [AdminCampaignController::class, 'store'])->name('campaigns.store');
            Route::get('/campaigns/segments', [AdminCampaignController::class, 'segments'])->middleware('can:admin.send_campaigns')->name('campaigns.segments');
            Route::post('/campaigns/segments', [AdminCampaignController::class, 'saveSegment'])->middleware('can:admin.send_campaigns')->name('campaigns.segments.store');
            Route::put('/campaigns/segments/{segment}', [AdminCampaignController::class, 'saveSegment'])->whereNumber('segment')->middleware('can:admin.send_campaigns')->name('campaigns.segments.update');
            Route::get('/campaigns/{campaign}', [AdminCampaignController::class, 'edit'])->whereNumber('campaign')->name('campaigns.edit');
            Route::put('/campaigns/{campaign}', [AdminCampaignController::class, 'update'])->whereNumber('campaign')->name('campaigns.update');
            Route::get('/campaigns/{campaign}/preview', [AdminCampaignController::class, 'preview'])->whereNumber('campaign')->name('campaigns.preview');
            Route::post('/campaigns/{campaign}/action', [AdminCampaignController::class, 'action'])->whereNumber('campaign')->middleware('can:admin.send_campaigns')->name('campaigns.action');
            Route::post('/campaigns/{campaign}/test', [AdminCampaignController::class, 'testEmail'])->whereNumber('campaign')->middleware('throttle:3,1')->name('campaigns.test');
        });
        Route::middleware('can:admin.staff')->group(function (): void {
            Route::get('/staff', [StaffDirectoryController::class, 'index'])->name('staff');
            Route::post('/staff', [StaffDirectoryController::class, 'store'])->middleware('throttle:10,1')->name('staff.store');
        });
        Route::get('/plans', [AdminManagementController::class, 'plans'])->middleware('can:admin.plans')->name('plans');
        Route::post('/plans', [AdminManagementController::class, 'savePlan'])->middleware('can:admin.plans')->name('plans.store');
        Route::put('/plans/{plan}', [AdminManagementController::class, 'savePlan'])->middleware('can:admin.plans')->name('plans.update');
        Route::post('/accounts/lookup', [AdminController::class, 'lookup'])->middleware(['can:admin.accounts', 'throttle:20,1'])->name('accounts.lookup');
        Route::get('/accounts/{user}', [AdminManagementController::class, 'account'])->whereNumber('user')->middleware('can:admin.accounts')->name('accounts.show');
        Route::post('/accounts/{user}/action', [AdminManagementController::class, 'accountAction'])->whereNumber('user')->middleware('can:admin.support')->name('accounts.action');
        Route::post('/accounts/{user}/email-reveal', [AdminManagementController::class, 'reveal'])->whereNumber('user')->middleware(['can:admin.support', 'throttle:6,1'])->name('accounts.reveal');
        Route::post('/accounts/{user}/recovery', [AdminManagementController::class, 'recovery'])->whereNumber('user')->middleware(['can:admin.support', 'throttle:6,1'])->name('accounts.recovery');
        Route::get('/operations', [AdminManagementController::class, 'operations'])->middleware('can:admin.operations')->name('operations');
        Route::post('/payments/{reference}/verify', [AdminManagementController::class, 'verifyPayment'])->where('reference', '[a-zA-Z0-9]{24,80}')->middleware(['can:admin.payments', 'throttle:6,1'])->name('payments.verify');
        Route::middleware('can:admin.marketing')->group(function (): void {
            Route::get('/automations', [AdminAutomationController::class, 'index'])->name('automations');
            Route::post('/automations', [AdminAutomationController::class, 'save'])->middleware('can:admin.send_campaigns')->name('automations.store');
            Route::put('/automations/{rule}', [AdminAutomationController::class, 'save'])->whereNumber('rule')->middleware('can:admin.send_campaigns')->name('automations.update');
            Route::post('/automations/{rule}/action', [AdminAutomationController::class, 'action'])->whereNumber('rule')->middleware('can:admin.send_campaigns')->name('automations.action');
            Route::get('/automations/{rule}/preview', [AdminAutomationController::class, 'preview'])->whereNumber('rule')->name('automations.preview');

            Route::get('/marketing', [AdminManagementController::class, 'marketing'])->name('marketing');
            Route::post('/marketing/followups', [AdminManagementController::class, 'draftFollowup'])->name('marketing.draft');
            Route::post('/marketing/followups/{message}', [AdminManagementController::class, 'followupAction'])->whereNumber('message')->middleware(['can:admin.send_campaigns', 'throttle:10,1'])->name('marketing.action');
        });
        Route::middleware('can:admin.content_media')->group(function (): void {
            Route::post('/content/media', [EditorialMediaController::class, 'store'])->middleware('throttle:20,1')->name('content.media.store');
            Route::get('/content/media/{asset}', [EditorialMediaController::class, 'show'])->whereUuid('asset')->name('content.media.show');
        });
        Route::middleware('can:admin.content')->group(function (): void {
            Route::get('/content/pages', [AdminContentController::class, 'index'])->defaults('kind', 'page')->name('content.pages');
            Route::get('/content/faqs', [AdminContentController::class, 'index'])->defaults('kind', 'faq')->name('content.faqs');
            Route::get('/content/posts', [AdminContentController::class, 'index'])->defaults('kind', 'post')->name('content.posts');
            Route::get('/content/new/{kind}', [AdminContentController::class, 'create'])->whereIn('kind', ['post', 'faq'])->name('content.create');
            Route::post('/content', [AdminContentController::class, 'store'])->name('content.store');
            Route::get('/content/{entry}/edit', [AdminContentController::class, 'edit'])->whereNumber('entry')->name('content.edit');
            Route::put('/content/{entry}', [AdminContentController::class, 'update'])->whereNumber('entry')->name('content.update');
            Route::get('/content/{entry}/preview', [AdminContentController::class, 'preview'])->whereNumber('entry')->name('content.preview');
            Route::post('/content/{entry}/publication', [AdminContentController::class, 'publication'])->whereNumber('entry')->middleware('can:admin.publish')->name('content.publication');
            Route::post('/content/{entry}/revisions/{revision}/restore', [AdminContentController::class, 'restore'])->whereNumber(['entry', 'revision'])->name('content.restore');
        });
        Route::get('/', [AdminController::class, 'index'])->name('index');
        Route::get('/accounts', [AdminController::class, 'accounts'])->middleware('can:admin.accounts')->name('accounts');
        Route::get('/payments', [AdminController::class, 'payments'])->middleware('can:admin.payments')->name('payments');
        Route::get('/audit', [AdminController::class, 'audit'])->middleware('can:admin.audit')->name('audit');
    });
});

Route::middleware(['signed', 'throttle:30,1'])->group(function (): void {
    Route::get('/staff-invitations/{token}', [StaffDirectoryController::class, 'show'])->whereAlphaNumeric('token')->name('staff.invitation');
    Route::post('/staff-invitations/{token}', [StaffDirectoryController::class, 'accept'])->whereAlphaNumeric('token')->middleware(['auth', 'verified'])->name('staff.accept');
});

Route::get('/start/{destination}', [JourneyHandoffController::class, 'start'])->whereIn('destination', ['register', 'login', 'billing'])->middleware('throttle:60,1')->name('journey.start');
Route::get('/journey/accept/{destination}', [JourneyHandoffController::class, 'accept'])->whereIn('destination', ['register', 'login', 'billing'])->middleware(['signed:relative', 'throttle:60,1'])->name('journey.accept');

Route::get('/privacy-policy', [PublicSiteController::class, 'legal'])->defaults('slug', 'privacy-policy')->name('public.privacy');
Route::get('/terms-of-service', [PublicSiteController::class, 'legal'])->defaults('slug', 'terms-of-service')->name('public.terms');
Route::permanentRedirect('/privacy', '/privacy-policy');
Route::permanentRedirect('/blog/privacy-policy', '/privacy-policy');
Route::get('/blog', [PublicBlogController::class, 'index'])->name('public.blog');
Route::get('/blog/{slug}', [PublicBlogController::class, 'show'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('public.blog.show');
Route::get('/content-media/{asset}', [EditorialMediaController::class, 'show'])->whereUuid('asset')->name('public.media');
Route::get('/sitemap.xml', [PublicBlogController::class, 'sitemap'])->name('public.sitemap');
Route::get('/robots.txt', [PublicBlogController::class, 'robots'])->name('public.robots');
Route::get('/mail/open/{token}', [CampaignTrackingController::class, 'open'])->where('token', '[a-zA-Z0-9]{64}')->middleware('throttle:campaign-tracking')->name('mail.open');
Route::get('/mail/click/{token}/{link}', [CampaignTrackingController::class, 'click'])->where('token', '[a-zA-Z0-9]{64}')->whereNumber('link')->middleware('throttle:campaign-tracking')->name('mail.click');
Route::get('/campaign-entry/{token}/{link}', [CampaignTrackingController::class, 'arrival'])->where('token', '[a-zA-Z0-9]{64}')->whereNumber('link')->name('mail.arrival');
Route::get('/mail/media/{token}/{asset}', [CampaignTrackingController::class, 'media'])->where('token', '[a-zA-Z0-9]{64}')->whereUuid('asset')->name('mail.media');
Route::get('/mail/test-media/{asset}', [CampaignTrackingController::class, 'testMedia'])->whereUuid('asset')->middleware('signed:relative')->name('mail.test_media');
Route::match(['GET', 'POST'], '/mail/unsubscribe/{token}', [CampaignTrackingController::class, 'unsubscribe'])->where('token', '[a-zA-Z0-9]{64}')->name('mail.unsubscribe');
Route::post('/webhooks/campaign-events', [CampaignTrackingController::class, 'webhook'])->middleware('throttle:120,1')->name('mail.webhook');
Route::get('/email-preferences/{user}', [CustomerPreferencesController::class, 'show'])->whereNumber('user')->middleware('signed:relative')->name('preferences.show');
Route::get('/email-settings', [CustomerPreferencesController::class, 'account'])->middleware('auth')->name('preferences.account');
Route::post('/email-preferences/{user}', [CustomerPreferencesController::class, 'update'])->whereNumber('user')->middleware(['signed:relative', 'throttle:6,1'])->name('preferences.update');

Route::get('/{destination}', [PublicSiteController::class, 'destination'])
    ->where('destination', '(?:features|use-cases|docs)/[a-z0-9-]+|docs|faq|testimonials')
    ->name('public.destination');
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
    Route::get('/profile/photo', [ProfilePhotoController::class, 'show'])->name('profile.photo');
    Route::post('/profile/photo', [ProfilePhotoController::class, 'store'])->middleware('throttle:10,1');
    Route::delete('/profile/photo', [ProfilePhotoController::class, 'destroy']);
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
    Route::put('/billing/studio-live', [BillingController::class, 'studioLive'])->name('billing.studio-live');
    Route::post('/billing/trial', [BillingController::class, 'startTrial'])->middleware('throttle:6,1')->name('billing.trial');
    Route::delete('/billing/auto-renewal', [BillingController::class, 'cancelRenewal'])->middleware('throttle:6,1,cancel-renewal')->name('billing.auto-renewal.cancel');
    Route::post('/billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:4,1')->name('billing.checkout');
    Route::get('/billing/return/{reference}', [BillingController::class, 'returned'])->where('reference', '[a-zA-Z0-9]{24,80}')->middleware('throttle:20,1')->name('billing.return');
});
Route::get('/output/{token}', [OutputController::class, 'show'])->where('token', '[a-zA-Z0-9]{64}')->name('output');
Route::get('/tv', [CompanionController::class, 'display'])->middleware('throttle:20,1')->name('companion.tv');
Route::get('/tv/status', [CompanionController::class, 'displayStatus'])->middleware('throttle:120,1')->name('companion.tv.status');
Route::view('/tv/cast', 'companion-cast')->name('companion.cast');
Route::get('/projector/{token}', [ProjectorController::class, 'show'])->where('token', '[a-zA-Z0-9]{64}')->name('projector');
Route::get('/output/{token}/state', [OutputController::class, 'state'])->where('token', '[a-zA-Z0-9]{64}')->name('output.state');
Route::get('/output/{token}/word-slides/{mediaAsset}/images/{ref}', [WordSlidesController::class, 'output'])->where('token', '[a-zA-Z0-9]{64}')->where('ref', '[a-f0-9]{64}')->name('output.word-image');
Route::get('/output/{token}/media/{mediaAsset}', [MediaController::class, 'output'])->where('token', '[a-zA-Z0-9]{64}')->name('output.media');
Route::middleware(['auth', EnsureCustomerOnboarding::class, EnsurePlanAccess::class])->group(function () {
    Route::get('/companion', [CompanionController::class, 'show'])->name('companion');
    Route::post('/studio/display', [CompanionController::class, 'pairStudioDisplay'])->middleware('throttle:6,1')->name('studio.display.pair');
    Route::prefix('studio/companion')->group(function () {
        Route::get('/state', [CompanionController::class, 'state']);
        Route::post('/display', [CompanionController::class, 'pairDisplay'])->middleware('throttle:6,1');
        Route::post('/code', [CompanionController::class, 'code'])->middleware('throttle:6,1');
        Route::post('/pair', [CompanionController::class, 'pair'])->middleware('throttle:6,1');
        Route::delete('/pair', [CompanionController::class, 'disconnect']);
        Route::delete('/pair/{pairing}', [CompanionController::class, 'revoke'])->whereUuid('pairing');
        Route::patch('/items/{item}/entry', [CompanionController::class, 'correct'])->whereNumber('item');
        Route::post('/control', [CompanionController::class, 'control'])->middleware('throttle:180,1');
    });
    Route::get('/studio/word-slides/branding', [WordSlidesController::class, 'branding'])->name('studio.word-branding');
    Route::post('/studio/word-slides', [WordSlidesController::class, 'store'])->middleware('throttle:6,1');
    Route::get('/studio/word-slides/{mediaAsset}', [WordSlidesController::class, 'show']);
    Route::put('/studio/word-slides/{mediaAsset}', [WordSlidesController::class, 'update']);
    Route::get('/studio/word-slides/{mediaAsset}/images/{ref}', [WordSlidesController::class, 'image'])->where('ref', '[a-f0-9]{64}')->name('studio.word-image');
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
    Route::put('/studio/worship-background', [StudioController::class, 'setWorshipBackground']);
    Route::get('/studio/save-receipts/{receipt}', [StudioController::class, 'saveReceipt'])->whereUuid('receipt');
    Route::get('/studio/library', [StudioController::class, 'library']);
    Route::prefix('studio/ticker')->group(function () {
        Route::get('/groups', [TickerController::class, 'index']);
        Route::post('/groups', [TickerController::class, 'store'])->middleware(StudioSaveReceipt::class);
        Route::patch('/groups/{tickerGroup}/content', [TickerController::class, 'updateContent'])->middleware(StudioSaveReceipt::class);
        Route::patch('/groups/{tickerGroup}/appearance', [TickerController::class, 'updateAppearance'])->middleware(StudioSaveReceipt::class);
        Route::put('/groups/{tickerGroup}', [TickerController::class, 'update'])->middleware(StudioSaveReceipt::class);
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
        Route::put('/editions', [BibleController::class, 'prepareEditions']);
        Route::get('/translations', [BibleController::class, 'translations']);
        Route::get('/books', [BibleController::class, 'books']);
        Route::get('/chapter', [BibleController::class, 'chapter']);
        Route::post('/preview', [BibleController::class, 'preview']);
        Route::post('/live', [BibleController::class, 'publish']);
    });
    Route::get('/', [StudioController::class, 'index'])->name('studio');
    Route::post('/studio/items', [StudioController::class, 'store'])->middleware(StudioSaveReceipt::class);
    Route::put('/studio/items/{item}', [StudioController::class, 'update'])->middleware(StudioSaveReceipt::class);
    Route::patch('/studio/items/{item}/group-content', [StudioController::class, 'updateGroupContent'])->middleware(StudioSaveReceipt::class);
    Route::patch('/studio/items/{item}/appearance', [StudioController::class, 'updateAppearance'])->middleware(StudioSaveReceipt::class);
    Route::patch('/studio/items/{item}/content', [StudioController::class, 'updateSongContent'])->middleware(StudioSaveReceipt::class);
    Route::delete('/studio/items/{item}', [StudioController::class, 'destroy']);
    Route::post('/studio/logos', [StudioController::class, 'upload']);
    Route::post('/studio/live', [StudioController::class, 'publish']);
    Route::delete('/studio/live', [StudioController::class, 'clear']);
    Route::put('/studio/branding/overlay', [StudioController::class, 'setLogoOverlay']);
    Route::patch('/studio/branding', [StudioController::class, 'selectLogo']);
    Route::put('/studio/branding', [StudioController::class, 'branding']);
    Route::post('/studio/output/record/{session}', ProgrammeRecordingController::class)->whereUuid('session')->middleware('throttle:12,1,record-start:');
    Route::delete('/studio/output/record/{session}', ProgrammeRecordingController::class)->whereUuid('session')->middleware('throttle:12,1,record-stop:');
    Route::get('/studio/youtube/connect', [YouTubeConnectionController::class, 'connect'])->middleware('throttle:10,1,youtube-connect:')->name('youtube.connect');
    Route::get('/studio/youtube/connected', [YouTubeConnectionController::class, 'connected'])->name('youtube.connected');
    Route::match(['get', 'patch'], '/studio/output/access', [CompanionController::class, 'outputAccess']);
    Route::match(['get', 'patch'], '/studio/companion/output/access', [CompanionController::class, 'outputAccess'])->name('companion.output.access');
    Route::get('/studio/youtube/callback', [YouTubeConnectionController::class, 'callback'])->middleware('throttle:10,1,youtube-callback:')->name('youtube.callback');
    Route::get('/studio/output/stream', ProgrammeStreamController::class)->middleware('throttle:40,1,stream-status:');
    Route::match(['post', 'delete'], '/studio/output/stream', ProgrammeStreamController::class)->middleware('throttle:40,1,stream-control:');
    Route::post('/studio/output/regenerate', [StudioController::class, 'regenerate'])->middleware('throttle:10,1');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::post('/webhooks/elastic-email', ElasticEmailWebhookController::class)->middleware('throttle:600,1')->name('webhooks.elastic-email');


Route::get('/{programmeAlias}', [OutputController::class, 'alias'])
    ->where('programmeAlias', '[a-z0-9][a-z0-9-]*-[a-z2-9]{6}')
    ->middleware('throttle:30,1,programme-link:')->name('programme.link');
require __DIR__.'/live-inputs.php';

require __DIR__.'/studio-audio.php';
