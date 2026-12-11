<?php

namespace App\Console\Commands;

use App\EmailOperations;
use Illuminate\Console\Command;

class EmailStatus extends Command
{
    protected $signature = 'email:status {--json : Output redacted readiness information as JSON}';

    protected $description = 'Inspect email transport, queue, scheduler and provider-event readiness without sending mail';

    public function handle(EmailOperations $operations): int
    {
        $status = $operations->status();
        if ($this->option('json')) {
            $this->line(json_encode($status, JSON_THROW_ON_ERROR));
        } else {
            $this->table(['Check', 'State', 'Details'], array_map(fn (array $check): array => [$check['label'], $check['state'], $check['detail']], $status['checks']));
        }

        return self::SUCCESS;
    }
}
