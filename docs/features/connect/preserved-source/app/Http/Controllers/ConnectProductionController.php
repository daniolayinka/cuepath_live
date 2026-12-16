<?php

namespace App\Http\Controllers;

use App\ConnectAccess;
use App\ConnectMedia;
use App\ConnectProduction;
use App\Models\ConnectMeeting;
use App\Models\ConnectParticipation;
use App\Models\LogoAsset;
use App\Models\StudioState;
use App\Models\User;
use App\PreviewComposition;
use App\WorkspaceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ConnectProductionController extends Controller
{
    public function production(Request $request, ConnectMeeting $meeting): JsonResponse
    {
        $data = $request->validate(['command_id' => ['required', 'uuid'], 'action' => ['required', 'in:take,off_air,end'],
            'expected_revision' => ['required', 'integer', 'min:0'], 'participation_id' => ['required_if:action,take', 'nullable', 'integer']]);
        app(ConnectAccess::class)->manage($request->user(), $meeting->community);
        if ($data['action'] === 'take' && ($request->exists('snapshot') || $request->exists('composition'))) {
            $snapshot = $request->validate([
                'snapshot' => ['sometimes', 'nullable', 'array:kind,name,subtitle,body,reference,template,layout,background,foreground,accent,logo_url,font_size,bold,italic,text_align,transparent,copyright,fums_token'],
                'snapshot.kind' => ['required_with:snapshot', 'in:song,bible,excerpt,lower_third'],
                'snapshot.name' => ['sometimes', 'nullable', 'string', 'max:100'],
                'snapshot.subtitle' => ['sometimes', 'nullable', 'string', 'max:150'],
                'snapshot.body' => ['sometimes', 'nullable', 'string', 'max:12000'],
                'snapshot.reference' => ['sometimes', 'nullable', 'string', 'max:1000'],
                'snapshot.template' => ['sometimes', 'in:plain,logo'],
                'snapshot.layout' => ['sometimes', 'in:full,left,right,quarter,lower'],
                'snapshot.background' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
                'snapshot.foreground' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
                'snapshot.accent' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
                'snapshot.logo_url' => ['sometimes', 'nullable', 'string', 'max:2048'],
                'snapshot.font_size' => ['sometimes', 'numeric', 'between:12,180'],
                'snapshot.bold' => ['sometimes', 'boolean'],
                'snapshot.italic' => ['sometimes', 'boolean'],
                'snapshot.transparent' => ['sometimes', 'boolean'],
                'snapshot.text_align' => ['sometimes', 'in:left,center,right'],
                'snapshot.copyright' => ['sometimes', 'nullable', 'string', 'max:3000'],
                'snapshot.fums_token' => ['sometimes', 'nullable', 'string', 'max:5000'],
            ]);
            $state = clone StudioState::forUser($request->user());
            if (array_key_exists('snapshot', $snapshot)) {
                if ($snapshot['snapshot']) {
                    app(WorkspaceAccess::class)->requireFeature($request->user(), $snapshot['snapshot']['kind']);
                    $logo = $snapshot['snapshot']['logo_url'] ?? null;
                    abort_if($logo && ! LogoAsset::where('user_id', $request->user()->workspaceId())->get()->contains(fn ($asset) => $asset->url === $logo), 422, 'Select a logo from this workspace.');
                }
                $state->snapshot = $snapshot['snapshot'];
            }
            app(PreviewComposition::class)->apply($request, $state);
            $data['desired_studio'] = $state->only('snapshot', 'background', 'ticker', 'revision');
            $data['programme'] = $state->livePayload();
            unset($data['programme']['prepared_media'], $data['programme']['community_feed']);
        }
        $command = app(ConnectProduction::class)->command($request->user(), $meeting, $data);

        return response()->json(['id' => $command->id, 'status' => $command->status, 'failure' => $command->failure], $command->status === 'pending' ? 202 : 200);
    }

    public function credentials(Request $request, ConnectMeeting $meeting): JsonResponse
    {
        $capability = $request->validate(['capability' => ['required', 'in:programme,contribution,monitor']])['capability'];
        abort_unless($meeting->status === 'active', 409, 'The Meeting is not active.');
        if ($capability === 'monitor') {
            app(ConnectAccess::class)->manage($request->user(), $meeting->community);
            $identity = 'operator:'.$request->user()->id;
        } else {
            app(ConnectAccess::class)->member($request->user(), $meeting->community);
            $participant = ConnectParticipation::where('meeting_id', $meeting->id)->where('user_id', $request->user()->id)
                ->whereNull('left_at')->where('last_seen_at', '>', now()->subSeconds(config('connect.presence_seconds')))->firstOrFail();
            abort_unless(hash_equals($participant->connection_id, (string) $request->input('connection_id')), 409, 'Your Meeting connection has changed.');
            if ($capability === 'programme' && $participant->status === 'on_air') {
                $capability = 'contributor_return';
            }
            if ($capability === 'contribution') {
                abort_unless(in_array($participant->status, ['approved', 'ready'], true), 403, 'Wait for contribution approval before enabling devices.');
            }
            $identity = 'participant:'.$participant->id.':'.($capability === 'programme' ? $participant->connection_id : $participant->media_generation);
        }

        return response()->json(app(ConnectMedia::class)->credentials($meeting, $capability, $identity))->header('Cache-Control', 'no-store, private');
    }

    public function feed(Request $request, string $token): JsonResponse
    {
        $state = StudioState::where('output_token', $token)->firstOrFail();
        $meeting = ConnectMeeting::findOrFail($state->community_feed['meeting_id'] ?? null);
        abort_unless($meeting->status === 'active' && $meeting->studio_user_id === $state->user_id && app(ConnectAccess::class)->mediaHealthy($meeting), 409, 'Community Feed is off air.');
        app(WorkspaceAccess::class)->requireFeature(User::findOrFail($state->user_id), 'connect');

        return response()->json(app(ConnectMedia::class)->credentials($meeting, 'feed', 'output:'.hash('sha256', $token).':'.Str::uuid()))->header('Cache-Control', 'no-store, private');
    }

    public function render(Request $request, ConnectMeeting $meeting, string $kind): Response
    {
        abort_unless($meeting->status === 'active' && in_array($kind, ['feed', 'programme', 'minus'], true), 404);
        $credentials = app(ConnectMedia::class)->request('/v1/renderer', ['meeting_id' => $meeting->id, 'generation' => $meeting->generation, 'kind' => $kind]);

        return Inertia::render('ConnectCompositor', ['meetingId' => $meeting->id, 'kind' => $kind, 'credentials' => $credentials,
            'pictureEndpoint' => URL::temporarySignedRoute('connect.render.picture', now()->addHours(6), ['meeting' => $meeting->id]),
            'audioEndpoint' => URL::temporarySignedRoute('connect.render.audio', now()->addHours(6), ['meeting' => $meeting->id]),
            'stateUrl' => URL::temporarySignedRoute('connect.render.state', now()->addHours(6), ['meeting' => $meeting->id])])->rootView('connect-output');
    }

    public function renderState(Request $request, ConnectMeeting $meeting): JsonResponse
    {
        abort_unless($meeting->status === 'active', 410);
        $state = StudioState::where('user_id', $meeting->studio_user_id)->firstOrFail();
        $operator = User::findOrFail($meeting->studio_user_id);
        abort_unless($operator->is_active && app(WorkspaceAccess::class)->owner($operator)?->is_active, 403);
        $payload = $state->livePayload();
        // The compositor is a trusted service. Prepared library media is still never a contribution source.
        unset($payload['prepared_media'], $payload['community_feed']);

        return response()->json(['programme' => $payload, 'generation' => $meeting->generation])->header('Cache-Control', 'no-store, private');
    }

    public function event(Request $request): JsonResponse
    {
        $timestamp = $request->header('X-Connect-Timestamp', '');
        $secret = (string) config('connect.media_secret');
        abort_unless(strlen($secret) >= 32 && ctype_digit($timestamp) && abs(now()->timestamp - (int) $timestamp) <= 60, 401);
        $signature = hash_hmac('sha256', $timestamp.'.'.$request->getPathInfo().'.'.$request->getContent(), $secret);
        abort_unless(hash_equals($signature, $request->header('X-Connect-Signature', '')), 401);
        $data = $request->validate(['event_id' => ['required', 'uuid'], 'meeting_id' => ['required', 'integer'], 'generation' => ['required', 'uuid'],
            'type' => ['required', 'in:heartbeat,committed,failed'], 'command_id' => ['required_unless:type,heartbeat', 'uuid'],
            'revision' => ['required_unless:type,heartbeat', 'integer'], 'ready' => ['required_if:type,heartbeat', 'boolean'],
            'output_ready' => ['required_if:type,committed', 'boolean'], 'private_routes_excluded' => ['required_if:type,committed', 'boolean']]);
        app(ConnectProduction::class)->acknowledge($data);

        return response()->json(['ok' => true]);
    }
}
