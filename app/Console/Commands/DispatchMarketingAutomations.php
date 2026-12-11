<?php

namespace App\Console\Commands;

use App\MarketingAutomations;
use Illuminate\Console\Command;

class DispatchMarketingAutomations extends Command
{
    protected $signature = 'marketing:dispatch-automations';

    protected $description = 'Queue due recipients for explicitly enabled marketing rules';

    public function handle(MarketingAutomations $automations): int
    {
        $this->info('Queued '.$automations->dispatchDue().' eligible automated reminders.');

        return self::SUCCESS;
    }
}
