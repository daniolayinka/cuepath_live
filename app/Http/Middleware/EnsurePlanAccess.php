<?php

namespace App\Http\Middleware;

use App\Models\GraphicItem;
use App\WorkspaceAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlanAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $access = app(WorkspaceAccess::class);
        $user = $request->user();
        if (! $user->isOwner()) {
            $access->requireFeature($user, 'team');
        }
        $feature = match (true) {
            $request->is('companion', 'studio/companion/*') => 'companion',
            $request->is('studio/documents', 'studio/documents/*', 'studio/word-slides', 'studio/word-slides/*') => 'file',
            $request->is('studio/bible/*') => 'bible',
            $request->is('studio/media', 'studio/media/*', 'studio/audio', 'studio/audio/*', 'studio/live-inputs/*', 'studio/live-inputs') => 'video',
            $request->is('studio/transcribe/*') => 'transcribe',
            $request->is('studio/ticker/*') => 'ticker',
            $request->is('studio/team', 'studio/team/*') => 'team',
            $request->is('studio/songs/import', 'studio/songs/import/*') => 'song',
            $request->is('studio/logos', 'studio/branding') && ! $request->isMethod('GET') => 'branding',
            default => null,
        };
        if ($feature) {
            $access->requireFeature($user, $feature);
        }
        $item = $request->route('item');
        if ($item instanceof GraphicItem) {
            abort_unless($item->user_id === $user->workspaceId(), 404);
            $access->requireFeature($user, $item->kind);
        }
        if (($request->is('studio/items', 'studio/live') || $item) && in_array($request->method(), ['POST', 'PUT', 'PATCH'], true)) {
            $kind = $request->input('kind');
            if (is_string($kind)) {
                $access->requireFeature($user, $kind);
            }
        }

        return $next($request);
    }
}
