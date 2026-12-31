<?php

namespace App\Http\Controllers;

use App\Models\StudioState;
use App\ProgrammeEgress;
use App\WorkspaceAccess;
use Illuminate\Http\Request;

class ProgrammeStreamController extends Controller
{
    public function __invoke(Request $request, ProgrammeEgress $egress, WorkspaceAccess $access)
    {
        $action = match ($request->method()) {
            'POST' => 'start', 'DELETE' => 'stop', default => 'status'
        };
        if ($action !== 'stop') {
            $access->requireFeature($request->user(), 'live_inputs');
        }
        $input = $action === 'start' ? $request->validate([
            'destination' => 'required|in:youtube', 'profile' => 'required|in:720p30,1080p30',
            'title' => 'required_without:stream_key|string|max:100',
            'stream_key' => ['sometimes', 'string', 'max:1024', 'regex:/^[a-zA-Z0-9_?&=.%-]+$/D'],
        ]) : [];

        return response()->json($egress->control(StudioState::forUser($request->user()), $action, $input) + ['channel' => $request->user()->youtube_connection['name'] ?? null])->header('Cache-Control', 'no-store');
    }
}
