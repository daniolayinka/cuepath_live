<?php

namespace App\Console\Commands;

use App\AdminAudit;
use App\PublicContent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PublishScheduledContent extends Command
{
    protected $signature = 'content:publish-due';

    protected $description = 'Publish approved content whose scheduled publication time has arrived';

    public function handle(PublicContent $content): int
    {
        $count = 0;
        $failures = 0;
        DB::table('content_entries')->where('status', 'scheduled')->where('scheduled_at', '<=', now())->orderBy('id')->chunkById(100, function ($entries) use ($content, &$count, &$failures): void {
            foreach ($entries as $entry) {
                try {
                    DB::transaction(function () use ($entry, $content, &$count): void {
                        $locked = DB::table('content_entries')->where('id', $entry->id)->lockForUpdate()->first();
                        if ($locked->status === 'scheduled' && $locked->scheduled_at <= now()->toDateTimeString()) {
                            $content->publish($locked, null);
                            $count++;
                        }
                    });
                } catch (\Throwable $exception) {
                    $failures++;
                    AdminAudit::record(null, 'content.publish', result: 'failed', details: ['entry_id' => $entry->id]);
                    Log::warning('Scheduled content publication failed', ['entry_id' => $entry->id, 'exception_type' => $exception::class]);
                }
            }
        });
        $this->info('Published '.$count.' scheduled entries.');

        if ($failures > 0) {
            $this->error($failures.' scheduled entries could not be published. Review the audit history and editorial images.');
        }

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
