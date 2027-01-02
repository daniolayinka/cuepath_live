<?php

namespace App\Http\Controllers;

use App\Models\StudioState;
use App\ProgrammeLink;
use Inertia\Inertia;
use Inertia\Response;

class ProjectorController extends Controller
{
    public function show(string $token): Response
    {
        $state = StudioState::where('output_token', $token)->firstOrFail();

        return Inertia::render('Projector', ['token' => $token, 'initial' => ProgrammeLink::closed($state) ? null : $state->livePayload(), 'settings' => OutputController::reverbSettings()]);
    }
}
