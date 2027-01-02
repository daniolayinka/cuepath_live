<?php

namespace App\Console\Commands;

use App\Models\StudioInputSession;
use App\Models\StudioState;
use App\ProgrammeBuffer;
use App\ProgrammeLink;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class ServeProgrammeBuffers extends Command
{
    protected $signature = 'studio:programme-buffer-worker {--once}';

    protected $description = 'Render one active programme at a time in an isolated headless browser';

    public function handle(ProgrammeBuffer $buffer): int
    {
        if (! $buffer->enabled()) {
            $this->error('Enable buffered output on a rendering host first.');

            return self::FAILURE;
        }
        $nextSweep = 0;
        do {
            if (time() >= $nextSweep) {
                $nextSweep = time() + 300;
                if (Cache::add('studio:programme-buffer:sweep', true, 300)) {
                    $this->sweep();
                }
            }
            $row = DB::transaction(function () {
                $table = DB::table('studio_programme_buffers');
                $row = (clone $table)->where(fn ($q) => $q->whereNull('heartbeat_at')->orWhere('heartbeat_at', '<', now()->subSeconds(30)))
                    ->orderBy('requested_at')->lockForUpdate()->first();
                if ($row) {
                    $row->previous_run = $row->run_id;
                    $row->run_id = (string) Str::uuid();
                    $table->where('studio_state_id', $row->studio_state_id)->update(['run_id' => $row->run_id, 'heartbeat_at' => now()]);
                }

                return $row;
            });
            if ($row) {
                $this->render($row, $buffer);
            } elseif (! $this->option('once')) {
                sleep(2);
            }
        } while (! $this->option('once'));

        return self::SUCCESS;
    }

    private function sweep(): void
    {
        $root = config('live-inputs.buffer_directory');
        if (! is_dir($root)) {
            return;
        }
        foreach (File::directories($root) as $dir) {
            $run = basename($dir);
            if (Str::isUuid($run) && ! is_link($dir) && filemtime($dir) < time() - 120
                && ! DB::table('studio_programme_buffers')->where('run_id', $run)->exists()) {
                File::deleteDirectory($dir);
            }
        }
    }

    private function render(object $row, ProgrammeBuffer $buffer): void
    {
        $directory = $buffer->directory($row->run_id);
        $claim = DB::table('studio_programme_buffers')->where('studio_state_id', $row->studio_state_id)->where('run_id', $row->run_id);
        $process = null;
        $tail = null;
        $retry = false;
        $started = time();
        try {
            if ($row->previous_run) {
                File::deleteDirectory($buffer->directory($row->previous_run));
            }
            while ((clone $claim)->exists()) {
                $state = StudioState::find($row->studio_state_id);
                if (! $state || ! $buffer->allowed($state) || hash('sha256', $state->output_token) !== $row->token_hash) {
                    break;
                }
                $session = StudioInputSession::where('studio_state_id', $state->id)->where('generation', $row->generation)->first();
                $active = $session && $session->lease_expires_at?->isFuture() && $session->prepared_inputs;
                if ($active) {
                    $tail = null;
                } else {
                    $tail ??= time();
                    if (! $process || time() - $tail >= 8) {
                        break;
                    }
                }
                if (! $process) {
                    File::ensureDirectoryExists($directory, 0700);
                    $url = ProgrammeLink::rendererUrl($state, config('customer.separate_hosts') ? config('customer.app_url') : config('app.url'), ['delivery' => 'immediate', 'renderer' => 1]);
                    $process = new Process(['node', base_path('scripts/programme-buffer.mjs')], base_path());
                    $process->setInput(json_encode(['url' => $url, 'directory' => $directory], JSON_THROW_ON_ERROR));
                    $process->setTimeout(null)->disableOutput()->start();
                }
                clearstatcache(true, $directory.'/index.m3u8');
                $lastSegment = @filemtime($directory.'/index.m3u8');
                $stalled = $lastSegment ? time() - $lastSegment > 15 : time() - $started > 45;
                if (! $process->isRunning() || $stalled) {
                    $retry = true;
                    $this->warn('No programme segments. Check Chrome and FFmpeg; retrying after the worker lease expires.');
                    break;
                }
                (clone $claim)->update(['heartbeat_at' => now()]);
                sleep(1);
            }
        } finally {
            $process?->stop(2);
            if ($retry) {
                (clone $claim)->update(['run_id' => null, 'heartbeat_at' => now()]);
            } else {
                (clone $claim)->delete();
            }
            File::deleteDirectory($directory);
        }
    }
}
