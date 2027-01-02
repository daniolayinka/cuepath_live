<?php

use App\Http\Middleware\CustomerSecurityHeaders;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\OutputHeaders;
use App\Http\Middleware\RecordCustomerJourney;
use App\Http\Middleware\SeparatePublicSite;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['cuepath_layout']);
        $middleware->validateCsrfTokens(except: ['webhooks/squad', 'webhooks/campaign-events', 'webhooks/elastic-email', 'mail/unsubscribe/*']);
        $middleware->append(SeparatePublicSite::class);
        $middleware->append(CustomerSecurityHeaders::class);
        $middleware->web(append: [EnsureActiveAccount::class, HandleInertiaRequests::class, OutputHeaders::class, RecordCustomerJourney::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (ThrottleRequestsException $exception, Request $request): ?RedirectResponse {
            if (! $request->expectsJson() && $request->routeIs('admin.verify.send', 'admin.verify.confirm')) {
                return redirect()->route('admin.verify', [], 303);
            }

            return null;
        });
        $exceptions->dontFlash(['stream_key']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
