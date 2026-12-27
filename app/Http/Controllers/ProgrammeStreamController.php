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
            'destination' => 'required|in:youtube,facebook', 'profile' => 'required|in:720p30,1080p30',
            'stream_key' => ['required', 'string', 'max:1024', 'regex:/^[a-zA-Z0-9_?&=.%-]+$/D'],
        ]) : [];

        return response()->json($egress->control(StudioState::forUser($request->user()), $action, $input))->header('Cache-Control', 'no-store');
    }
}
