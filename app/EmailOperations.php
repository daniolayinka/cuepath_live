<?php

namespace App;

use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class EmailOperations
{
    public function schedulerHeartbeat(): void
    {
        Cache::put('email-operations:scheduler', now()->timestamp, now()->addMinutes(15));
    }

    public function workerHeartbeat(Looping $event): void
    {
        if ($event->connectionName !== config('campaigns.queue_connection') || ! in_array(config('campaigns.queue'), explode(',', (string) $event->queue), true)) {
            return;
        }
        if (Cache::add('email-operations:worker-throttle', true, 30)) {
            Cache::put('email-operations:worker', now()->timestamp, now()->addMinutes(15));
        }
    }

    /** @return array<string, mixed> */
    public function status(): array
    {
        $mailer = config('campaigns.mailer') ?: config('mail.default');
        $transport = config('mail.mailers.'.$mailer.'.transport', $mailer);
        $host = strtolower((string) config('mail.mailers.'.$mailer.'.host'));
        $sandbox = in_array($transport, ['log', 'array'], true) || str_contains($host, 'sandbox.smtp.mailtrap.io') || $host === 'mailpit';
        $credentialsMissing = ($transport === 'elastic_email_api' && ! config('services.elastic_email.api_key')) || $host === 'smtp.elasticemail.com' && (! config('mail.mailers.'.$mailer.'.username') || ! config('mail.mailers.'.$mailer.'.password'));
        $sender = (string) config('mail.from.address');
        $senderValid = filter_var($sender, FILTER_VALIDATE_EMAIL) && ! preg_match('/@(example\.(com|test|org)|localhost)$/i', $sender);
        $worker = Cache::get('email-operations:worker');
        $scheduler = Cache::get('email-operations:scheduler');
        $async = ! in_array(config('queue.connections.'.config('campaigns.queue_connection').'.driver'), ['sync', 'null', 'deferred', 'background', null], true);
        $secret = config('campaigns.webhook_secret');
        $elasticSecret = config('services.elastic_email.webhook_secret');
        $elasticEvents = is_string($elasticSecret) && strlen($elasticSecret) >= 32;
        $eventsEnabled = (is_string($secret) && strlen($secret) >= 32) || $elasticEvents;
        $checks = [
            ['key' => 'transport', 'label' => 'Email transport', 'state' => $sandbox ? 'sandbox' : ($credentialsMissing ? 'attention' : 'configured'), 'detail' => $credentialsMissing ? 'Configure credentials for the selected Elastic Email mailer before sending.' : ($sandbox ? 'Messages are captured for testing; customer delivery is not established.' : 'A sending transport is configured. Inbox delivery still needs a provider acceptance test.')],
            ['key' => 'sender', 'label' => 'Sender address', 'state' => $senderValid ? 'configured' : 'attention', 'detail' => $senderValid ? 'A sender address is configured. Domain authentication must be verified with the provider.' : 'Configure a verified sending-domain address before live sending.'],
            ['key' => 'queue', 'label' => 'Campaign queue', 'state' => $async ? 'configured' : 'attention', 'detail' => $async ? 'Campaigns and follow-ups use an asynchronous queue.' : 'Configure an asynchronous campaign queue connection.'],
            ['key' => 'worker', 'label' => 'Campaign worker', 'state' => $worker && $worker > now()->subMinutes(3)->timestamp ? 'observed' : 'attention', 'detail' => $worker ? 'Last heartbeat: '.gmdate('Y-m-d H:i:s', $worker).' UTC.' : 'No recent campaign worker heartbeat has been observed in this cache store.'],
            ['key' => 'scheduler', 'label' => 'Scheduler', 'state' => $scheduler && $scheduler > now()->subMinutes(3)->timestamp ? 'observed' : 'attention', 'detail' => $scheduler ? 'Last heartbeat: '.gmdate('Y-m-d H:i:s', $scheduler).' UTC.' : 'No scheduler heartbeat has been observed in this cache store.'],
            ['key' => 'events', 'label' => 'Delivery events', 'state' => $eventsEnabled ? 'configured' : 'attention', 'detail' => $eventsEnabled ? 'Signed event receiver enabled. Connect the provider or a validating adapter and verify a real event.' : 'The delivery-event receiver is disabled until its signing secret and provider adapter are configured.'],
        ];

        return ['checks' => $checks, 'sandbox' => $sandbox, 'connection' => config('campaigns.queue_connection'), 'queue' => config('campaigns.queue'), 'cache_store' => config('cache.default'), 'mailer' => $mailer, 'elastic_events' => $elasticEvents, 'elastic_webhook_url' => route('webhooks.elastic-email'),
            'queued' => DB::table('campaign_recipients')->where('status', 'queued')->count(), 'uncertain' => DB::table('campaign_recipients')->where('status', 'outcome_unknown')->count(),
            'oldest_queued_at' => DB::table('campaign_recipients')->where('status', 'queued')->min('updated_at'),
            'last_provider_event_at' => DB::table('campaign_events')->whereNotNull('dedupe_key')->max('occurred_at')];
    }
}
