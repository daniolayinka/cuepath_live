<?php

namespace App\Http\Controllers;

use App\Models\StudioState;
use App\ProgrammeLink;
use App\RemoteProductionStatus;
use App\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Process;

class ProgrammeRecordingController extends Controller
{
    public function __invoke(Request $request, string $session, WorkspaceAccess $access)
    {
        $user = $request->user();
        $stop = "programme-record-stop-{$user->id}-{$session}";
        if ($request->isMethod('delete')) {
            Cache::put($stop, true, 120);

            return response()->noContent();
        }
        $access->requireFeature($user, 'live_inputs');
        abort_unless(config('programme-stream.local_recording'), 503, 'Programme recording is unavailable on this installation.');
        abort_unless($request->header('X-CuePath-Recording-Format') === 'mp4', 409, 'Refresh Studio to start an MP4 recording.');
        $state = StudioState::forUser($user);
        $origin = config('customer.separate_hosts') ? config('customer.app_url') : config('app.url');
        $url = ProgrammeLink::rendererUrl($state, $origin, ['renderer' => 1]);
        $lock = Cache::lock('programme-record-'.$state->id, 60);
        abort_unless($lock->get(), 409, 'A recording is already running for this Programme.');

        // Reserve renderer capacity before starting a long-lived HTTP response.
        $slot = null;
        for ($i = 0; $i < config('programme-stream.recording_slots'); $i++) {
            $candidate = Cache::lock('programme-recorder-slot-'.$i, 60);
            if ($candidate->get()) {
                $slot = $candidate;
                break;
            }
        }
        if (! $slot) {
            $lock->release();
            abort(503, 'All Programme recorders are busy. Try again shortly.');
        }

        return response()->stream(function () use ($user, $state, $session, $stop, $url, $lock, $slot, $access) {
            ignore_user_abort(true);
            set_time_limit(0);
            $process = new Process([config('programme-stream.node'), base_path('scripts/programme-buffer.mjs')], base_path());
            $process->setInput(json_encode(['url' => $url, 'localRecording' => true, 'pictureDelayMs' => config('programme-stream.picture_delay_ms'), 'ffmpeg' => config('programme-stream.ffmpeg')]));
            $process->setTimeout(21600);
            $process->setIdleTimeout(35);
            $check = time();
            $stopping = false;
            $hasMedia = false;
            $nextStopCheck = 0;
            $nextReport = 0;
            try {
                Cache::put('programme-active-recording-'.$state->id, $session, 60);
                $process->start();
                foreach ($process->getIterator(Process::ITER_NON_BLOCKING) as $type => $bytes) {
                    if ($type === Process::OUT && $bytes !== '') {
                        $hasMedia = true;
                        if (time() >= $nextReport) {
                            RemoteProductionStatus::observe($user->id, 'recording', 'Recording');
                            $nextReport = time() + 5;
                        }
                        echo $bytes;
                        if (ob_get_level()) {
                            ob_flush();
                        }
                        flush();
                    }
                    if (connection_aborted()) {
                        break;
                    }
                    if (! $stopping && microtime(true) >= $nextStopCheck) {
                        $nextStopCheck = microtime(true) + 0.5;
                        if (Cache::get($stop)) {
                            if (! $hasMedia) {
                                break;
                            }
                            $process->signal(PHP_OS_FAMILY === 'Darwin' ? 30 : 10); // SIGUSR1 finalises the encoder.
                            $stopping = true;
                        }
                    }
                    if (time() - $check >= 10) {
                        $check = time();
                        $currentState = $state->fresh();
                        $operator = $user->fresh();
                        if (! $slot->refresh() || ! $lock->refresh() || ! $operator?->is_active || ! $access->allows($operator, 'live_inputs')
                            || (! $operator->isOwner() && ! $access->allows($operator, 'team'))
                            || $currentState?->output_token !== $state->output_token) {
                            break;
                        }
                        Cache::put('programme-active-recording-'.$state->id, $session, 60);
                        ProgrammeLink::presence($currentState);
                    }
                    if ($bytes === '') {
                        usleep(50000);
                    }
                }
            } catch (\Exception $error) {
                // A truncated stream tells the editor to recover the completed chunks.
                logger()->warning('Programme recorder interrupted', ['studio_state_id' => $state->id, 'reason' => $error::class, 'stopping' => $stopping]);
            } finally {
                $process->stop(2);
                RemoteProductionStatus::observe($user->id, 'recording', 'Recorder stopped');
                if (ProgrammeLink::recording($state) === $session) {
                    Cache::forget('programme-active-recording-'.$state->id);
                }
                $slot->release();
                $lock->release();
                Cache::forget($stop);
            }
        }, 200, ['Content-Type' => 'application/x-cuepath-recording', 'X-CuePath-Recording-Format' => 'mp4', 'Cache-Control' => 'no-store, no-transform', 'X-Accel-Buffering' => 'no']);
    }
}
