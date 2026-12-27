<?php

namespace App\Providers;

use App\AdminAudit;
use App\EmailOperations;
use App\Mail\ElasticEmailTransport;
use App\Models\User;
use App\StaffAccess;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->environment('local') && $this->app->runningInConsole()) {
            DevCommands::artisan('queue:work '.escapeshellarg(config('campaigns.queue_connection')).' --queue='.escapeshellarg(config('campaigns.queue')).' --tries=1 --timeout=60', 'campaigns');
            DevCommands::artisan('schedule:work', 'scheduler');
        }
        User::updated(function (User $user): void {
            if ($user->isOwner() && $user->wasChanged('studio_live_until') && ! $user->studio_live_until) {
                DB::afterCommit(fn () => Artisan::call('live-inputs:reconcile', ['--workspace' => $user->id]));
            }
        });
        Mail::extend('elastic_email_api', fn (array $config = []): ElasticEmailTransport => new ElasticEmailTransport);
        Queue::looping(fn (Looping $event) => app(EmailOperations::class)->workerHeartbeat($event));
        foreach (StaffAccess::PERMISSIONS as $permission => $roles) {
            Gate::define($permission, function (User $user) use ($permission): bool {
                $allowed = StaffAccess::allows($user, $permission);
                if (! $allowed && in_array($user->staff_role, StaffAccess::ROLES, true)) {
                    AdminAudit::record($user->id, $permission, result: 'denied');
                }

                return $allowed;
            });
        }
        RateLimiter::for('admin-code-send', fn (Request $request) => Limit::perMinute(1)->by($request->user()->id));
        RateLimiter::for('campaign-tracking', fn (Request $request) => Limit::perMinute(120)->by(hash('sha256', (string) $request->route('token')).':'.$request->route()->getName()));
        RateLimiter::for('admin-code-confirm', fn (Request $request) => Limit::perMinutes(10, 5)->by($request->user()->id));
        RateLimiter::for('verification-links', fn (Request $request) => Limit::perMinute(6)->by($request->user()->id));
        RateLimiter::for('verification-emails', fn (Request $request) => Limit::perMinute(3)->by($request->user()->id));
        VerifyEmail::createUrlUsing(function (object $user): string {
            return rtrim(config('app.url'), '/').URL::temporarySignedRoute(
                'verification.verify',
                now()->addMinutes(config('auth.verification.expire', 60)),
                ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
                absolute: false,
            );
        });
        ResetPassword::createUrlUsing(fn (object $user, string $token): string => rtrim(config('app.url'), '/').route('password.reset', ['token' => $token, 'email' => $user->email], false));
    }
}
