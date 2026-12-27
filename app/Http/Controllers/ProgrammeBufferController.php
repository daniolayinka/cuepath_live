<?php

namespace App\Http\Controllers;

use App\Models\StudioState;
use App\ProgrammeBuffer;
use App\StudioInputOwnership;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProgrammeBufferController extends Controller
{
    public function start(Request $request, StudioInputOwnership $ownership, ProgrammeBuffer $buffer)
    {
        abort_unless($buffer->enabled(), 503, 'Buffered output is unavailable.');
        $d = $request->validate(['client_id' => 'required|uuid', 'generation' => 'required|uuid', 'input_id' => 'required|uuid']);
        DB::transaction(function () use ($d, $ownership, $buffer) {
            $session = $ownership->locked($d['client_id'], $d['generation']);
            abort_unless(in_array($d['input_id'], $session->prepared_inputs ?? [], true), 409);
            $buffer->request($session, StudioState::findOrFail($session->studio_state_id));
        });

        return response()->noContent();
    }

    public function file(string $token, string $run, string $file, ProgrammeBuffer $buffer)
    {
        $state = StudioState::where('output_token', $token)->firstOrFail();
        abort_unless($buffer->allowed($state) && DB::table('studio_programme_buffers')->where('studio_state_id', $state->id)
            ->where('token_hash', hash('sha256', $token))->where('run_id', $run)->exists(), 404);
        $path = $buffer->directory($run).'/'.$file;
        abort_unless(is_file($path), 404);

        if ($location = config('live-inputs.buffer_internal_location')) {
            return response('', 200, ['X-Accel-Redirect' => rtrim($location, '/').'/'.$run.'/'.$file,
                'Content-Type' => $file === 'index.m3u8' ? 'application/vnd.apple.mpegurl' : 'video/mp2t']);
        }

        return response()->file($path, ['Content-Type' => $file === 'index.m3u8' ? 'application/vnd.apple.mpegurl' : 'video/mp2t']);
    }
}
