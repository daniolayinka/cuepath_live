<?php

namespace App\Http\Middleware;

use App\Models\StudioState;
use App\ProgrammeLink;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OutputHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->route('token');
        if (is_string($token) && $request->is('output/*/*') && $request->session()->get('programme_renderer') !== $token) {
            $state = StudioState::where('output_token', $token)->firstOrFail();
            $request->attributes->set('receiver_state', $state);
            $studioMonitor = $request->boolean('studio_monitor') && $request->user() && $request->user()->id === $state->user_id;
            if ($studioMonitor && $request->routeIs('output.state')) {
                ProgrammeLink::presence($state);
            }
            if (! $studioMonitor && ProgrammeLink::closed($state)) {
                return response()->json(['closed' => true], 423)->header('Cache-Control', 'no-store');
            }
        }
        $response = $next($request);
        if ($request->routeIs('programme.link') || $request->is('output/*', 'projector/*', 'join/*', 'studio/songs/import*')) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('Referrer-Policy', 'no-referrer');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
