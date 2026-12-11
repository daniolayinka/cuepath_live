<?php

namespace App\Console\Commands;

use App\CampaignService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DispatchScheduledCampaigns extends Command
{
    protected $signature = 'campaigns:dispatch-due';

    protected $description = 'Queue reviewed email campaigns whose scheduled send time has arrived';

    public function handle(CampaignService $service): int
    {
        $count = 0;
        DB::table('email_campaigns')->where('status', 'scheduled')->where('scheduled_at', '<=', now())->orderBy('id')->chunkById(100, function ($campaigns) use ($service, &$count): void {
            foreach ($campaigns as $campaign) {
                $service->start($campaign->id);
                $count++;
            }
        });
        $this->info('Processed '.$count.' due campaigns.');

        return self::SUCCESS;
    }
}
