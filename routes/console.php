<?php

use App\EmailOperations;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => app(EmailOperations::class)->schedulerHeartbeat())->name('email-operations-heartbeat')->everyMinute();
Schedule::command('marketing:dispatch-automations')->everyFiveMinutes()->withoutOverlapping();

Schedule::command('content:publish-due')->everyMinute()->withoutOverlapping();
Schedule::command('campaigns:dispatch-due')->everyMinute()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('studio-audio:reconcile')->everyMinute()->withoutOverlapping();

Schedule::command('live-inputs:reconcile')->everyMinute()->withoutOverlapping();

Schedule::command('word-slides:cleanup')->hourly()->withoutOverlapping();

Schedule::call(function () {
    if (! \Illuminate\Support\Facades\Schema::hasColumn('studio_states', 'programme_stream')) {
        return;
    }
    foreach (\App\Models\StudioState::where('programme_stream_active', true)->lazyById() as $state) {
        if (in_array($state->programme_stream['status'], ['ended', 'failed'], true)) {
            continue;
        }
        $user = \App\Models\User::find($state->user_id);
        $mayStream = $user && app(\App\WorkspaceAccess::class)->allows($user, 'live_inputs')
            && ($user->isOwner() || app(\App\WorkspaceAccess::class)->allows($user, 'team'));
        try {
            app(\App\ProgrammeEgress::class)->control($state, $mayStream && config('programme-stream.enabled') ? 'status' : 'stop');
        } catch (\Exception) {
            logger()->warning('Programme stream reconciliation pending', ['studio_state_id' => $state->id]);
        }
    }
})->name('programme-stream-reconcile')->everyMinute()->withoutOverlapping();
Schedule::command('billing:renew-due')->everyFiveMinutes()->withoutOverlapping();
