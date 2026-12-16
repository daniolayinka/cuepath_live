<?php

namespace App\Http\Controllers;

use App\ConnectAccess;
use App\ConnectMedia;
use App\ConnectProduction;
use App\Models\ConnectCommunity;
use App\Models\ConnectMeeting;
use App\Models\ConnectMembership;
use App\Models\ConnectParticipation;
use App\Models\ConnectProductionCommand;
use App\Models\StudioState;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ConnectController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        app(ConnectAccess::class)->enabled();
        $community = ConnectCommunity::whereHas('memberships', fn ($query) => $query->where('user_id', $request->user()->id)->where('status', 'active'))
            ->orderByRaw('CASE WHEN workspace_id = ? THEN 0 ELSE 1 END', [$request->user()->workspaceId()])->orderBy('id')->first();

        return $community ? redirect('/connect/communities/'.$community->slug) : Inertia::render('ConnectHome');
    }

    private function communityPayload(ConnectCommunity $community): array
    {
        return [...$community->only('id', 'name', 'slug', 'description'), 'source_id' => 'community-feed:'.$community->id,
            'url' => '/connect/communities/'.$community->slug,
            'active_meeting' => $community->meetings()->where('status', 'active')->first()?->only('id', 'title', 'status', 'capacity')];
    }

    public function community(Request $request, ConnectCommunity $community): Response
    {
        $membership = ConnectMembership::where('community_id', $community->id)->where('user_id', $request->user()->id)->first();
        abort_if($membership && $membership->status !== 'active', 403, 'Your access to this Community has been removed.');

        $member = $membership?->status === 'active';
        $members = $member ? $community->memberships()->join('users', 'users.id', '=', 'connect_memberships.user_id')
            ->where('connect_memberships.status', 'active')->where('users.is_active', true)->orderBy('users.name')->orderBy('users.id')
            ->paginate(50, ['users.id', 'users.name']) : null;

        return Inertia::render('ConnectCommunity', ['community' => $this->communityPayload($community), 'member' => $member,
            'meetings' => $member ? $community->meetings()->whereIn('status', ['active', 'scheduled'])->orderBy('scheduled_at')->orderBy('id')->get(['id', 'title', 'status', 'scheduled_at', 'started_at']) : [],
            'members' => $members]);
    }

    public function joinCommunity(Request $request, ConnectCommunity $community): JsonResponse
    {
        $membership = DB::transaction(function () use ($request, $community): ConnectMembership {
            ConnectCommunity::lockForUpdate()->findOrFail($community->id);
            $membership = ConnectMembership::firstOrCreate(['community_id' => $community->id, 'user_id' => $request->user()->id]);
            abort_unless($membership->status === 'active', 403, 'Your Community membership is not active.');

            return $membership;
        });

        return response()->json(['status' => $membership->status]);
    }

    public function manage(Request $request): Response
    {
        $community = ConnectCommunity::where('workspace_id', $request->user()->workspaceId())->first();
        if ($community) {
            app(ConnectAccess::class)->manage($request->user(), $community);
        } else {
            app(ConnectAccess::class)->create($request->user());
        }

        return Inertia::render('ConnectManage', ['community' => $community ? $this->communityPayload($community) : null]);
    }

    public function createCommunity(Request $request): JsonResponse
    {
        app(ConnectAccess::class)->create($request->user());
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'unique:connect_communities,slug'], 'description' => ['nullable', 'string', 'max:1000']]);
        $community = DB::transaction(function () use ($request, $data): ConnectCommunity {
            User::lockForUpdate()->findOrFail($request->user()->workspaceId());
            abort_if(ConnectCommunity::where('workspace_id', $request->user()->workspaceId())->exists(), 409, 'Your account already has a Community.');

            $community = ConnectCommunity::create([...$data, 'workspace_id' => $request->user()->workspaceId()]);
            foreach (array_unique([$request->user()->workspaceId(), $request->user()->id]) as $userId) {
                ConnectMembership::create(['community_id' => $community->id, 'user_id' => $userId]);
            }

            return $community;
        });

        return response()->json($this->communityPayload($community), 201);
    }

    public function source(Request $request): JsonResponse
    {
        $community = ConnectCommunity::where('workspace_id', $request->user()->workspaceId())->first();
        if (! $community) {
            return response()->json(['community' => null, 'meeting' => null, 'user_id' => $request->user()->id]);
        }
        app(ConnectAccess::class)->manage($request->user(), $community);
        $meeting = $community->meetings()->where('status', 'active')->first();

        return response()->json(['community' => $this->communityPayload($community), 'meeting' => $meeting ? $this->meetingPayload($meeting) : null, 'user_id' => $request->user()->id]);
    }

    public function managementState(Request $request, ConnectCommunity $community): JsonResponse
    {
        app(ConnectAccess::class)->manage($request->user(), $community);
        $members = $community->memberships()->join('users', 'users.id', '=', 'connect_memberships.user_id')
            ->orderBy('users.name')->paginate(50, ['connect_memberships.id', 'connect_memberships.user_id', 'connect_memberships.status', 'users.name', 'users.email']);
        $meetings = $community->meetings()->orderByDesc('created_at')->limit(30)->get();

        return response()->json(['community' => $this->communityPayload($community), 'members' => $members,
            'meetings' => $meetings->map(fn ($meeting) => $this->meetingPayload($meeting)), 'media_configured' => app(ConnectMedia::class)->configured()]);
    }

    public function membership(Request $request, ConnectCommunity $community, ConnectMembership $membership): JsonResponse
    {
        app(ConnectAccess::class)->manage($request->user(), $community);
        abort_unless($membership->community_id === $community->id, 404);
        $status = $request->validate(['status' => ['required', 'in:active,suspended']])['status'];
        $membership->update(['status' => $status]);
        if ($status === 'suspended') {
            $participants = ConnectParticipation::where('user_id', $membership->user_id)->whereNull('left_at')
                ->whereIn('meeting_id', $community->meetings()->select('id'))->get();
            foreach ($participants as $participant) {
                $meeting = ConnectMeeting::findOrFail($participant->meeting_id);
                $this->revoke($meeting, $participant, true);
                $wasLive = in_array($participant->status, ['on_air', 'take_pending'], true);
                $participant->update(['status' => 'removed', 'left_at' => now(), 'consented_at' => null]);
                if ($wasLive) {
                    DB::transaction(fn () => app(ConnectProduction::class)->invalidate($meeting));
                }
            }
        }

        return response()->json(['status' => $membership->status]);
    }

    public function createMeeting(Request $request, ConnectCommunity $community): JsonResponse
    {
        app(ConnectAccess::class)->manage($request->user(), $community);
        app(ConnectAccess::class)->create($request->user());
        $data = $request->validate(['title' => ['required', 'string', 'max:160'], 'scheduled_at' => ['nullable', 'date']]);
        $meeting = $community->meetings()->create([...$data, 'capacity' => app(ConnectAccess::class)->capacity(), 'generation' => (string) Str::uuid()]);

        return response()->json($this->meetingPayload($meeting), 201);
    }

    public function start(Request $request, ConnectMeeting $meeting): JsonResponse
    {
        app(ConnectAccess::class)->manage($request->user(), $meeting->community);
        app(ConnectAccess::class)->create($request->user());
        DB::transaction(function () use ($request, $meeting): void {
            ConnectCommunity::lockForUpdate()->findOrFail($meeting->community_id);
            $meeting = ConnectMeeting::lockForUpdate()->findOrFail($meeting->id);
            if ($meeting->status === 'active') {
                return;
            }
            abort_unless($meeting->status === 'scheduled', 409, 'An ended Meeting cannot be restarted. Create a new Meeting.');
            abort_if(ConnectMeeting::where('community_id', $meeting->community_id)->where('status', 'active')->exists(), 409, 'This Community already has an active Meeting.');
            abort_if(ConnectMeeting::where('studio_user_id', $request->user()->id)->where('status', 'active')->exists(), 409, 'This studio output is already bound to a Meeting.');
            StudioState::forUser($request->user());
            $meeting->update(['status' => 'active', 'started_at' => now(), 'studio_user_id' => $request->user()->id,
                'capacity' => app(ConnectAccess::class)->capacity(), 'generation' => (string) Str::uuid(), 'revision' => $meeting->revision + 1]);
        });
        if (app(ConnectMedia::class)->configured()) {
            $meeting->refresh();
            app(ConnectMedia::class)->request('/v1/meetings/start', ['meeting_id' => $meeting->id, 'generation' => $meeting->generation,
                'source_id' => 'community-feed:'.$meeting->community_id, 'studio_user_id' => $meeting->studio_user_id, 'render_urls' => collect(['feed', 'programme', 'minus'])->mapWithKeys(fn ($kind) => [$kind => URL::temporarySignedRoute('connect.render', now()->addMinutes(5), ['meeting' => $meeting->id, 'kind' => $kind])])->all()]);
        }

        return response()->json($this->meetingPayload($meeting->fresh()));
    }

    public function end(Request $request, ConnectMeeting $meeting): JsonResponse
    {
        app(ConnectAccess::class)->manage($request->user(), $meeting->community);
        if ($meeting->status === 'ended') {
            return response()->json(['status' => 'ended']);
        }
        if (app(ConnectMedia::class)->configured()) {
            $data = $request->validate(['command_id' => ['required', 'uuid'], 'expected_revision' => ['required', 'integer', 'min:0']]);
            $command = app(ConnectProduction::class)->command($request->user(), $meeting, [...$data, 'action' => 'end']);

            return response()->json(['status' => 'ending', 'command_id' => $command->id], 202);
        }
        DB::transaction(function () use ($meeting): void {
            $meeting = ConnectMeeting::lockForUpdate()->findOrFail($meeting->id);
            app(ConnectProduction::class)->invalidate($meeting);
            $meeting->update(['status' => 'ended', 'ended_at' => now(), 'revision' => $meeting->revision + 1]);
            $meeting->participations()->update(['left_at' => now()]);
        });

        return response()->json(['status' => 'ended']);
    }

    public function meeting(Request $request, ConnectMeeting $meeting): Response
    {
        app(ConnectAccess::class)->member($request->user(), $meeting->community);

        return Inertia::render('ConnectMeeting', ['community' => $this->communityPayload($meeting->community), 'meeting' => $this->meetingPayload($meeting)]);
    }

    private function meetingPayload(ConnectMeeting $meeting): array
    {
        return [...$meeting->only('id', 'title', 'status', 'scheduled_at', 'started_at', 'ended_at', 'revision', 'capacity', 'studio_user_id'),
            'media_ready' => app(ConnectAccess::class)->mediaHealthy($meeting)];
    }

    private function activeParticipant(Request $request, ConnectMeeting $meeting): ConnectParticipation
    {
        app(ConnectAccess::class)->member($request->user(), $meeting->community);
        abort_unless($meeting->status === 'active', 409, 'This Meeting is not active.');
        $participant = $meeting->participations()->where('user_id', $request->user()->id)->whereNull('left_at')->firstOrFail();
        abort_unless(hash_equals($participant->connection_id, (string) $request->input('connection_id')), 409, 'Your Meeting connection has changed. Join again.');

        return $participant;
    }

    public function joinMeeting(Request $request, ConnectMeeting $meeting): JsonResponse
    {
        app(ConnectAccess::class)->member($request->user(), $meeting->community);
        $data = $request->validate(['connection_id' => ['required', 'uuid']]);
        $participant = DB::transaction(function () use ($meeting, $request, $data): ConnectParticipation {
            $meeting = ConnectMeeting::lockForUpdate()->findOrFail($meeting->id);
            abort_unless($meeting->status === 'active', 409, 'This Meeting is not active.');
            $existing = $meeting->participations()->where('user_id', $request->user()->id)->first();
            $recent = now()->subSeconds(config('connect.presence_seconds'));
            if ($existing && ! $existing->left_at && $existing->last_seen_at?->gt($recent)) {
                abort_unless($existing->connection_id === $data['connection_id'], 409, 'You are already in this Meeting in another window or device. Leave there first.');
                $existing->update(['last_seen_at' => now()]);

                return $existing;
            }
            abort_if($existing && in_array($existing->status, ['on_air', 'take_pending', 'ready'], true) && ! $existing->left_at, 409, 'Your previous media connection is being removed. Wait before rejoining.');
            abort_if($meeting->participations()->whereNull('left_at')->where('last_seen_at', '>', $recent)->count() >= $meeting->capacity, 409, 'This Meeting is full. Please try again when a Participant leaves.');

            return ConnectParticipation::updateOrCreate(['meeting_id' => $meeting->id, 'user_id' => $request->user()->id],
                ['connection_id' => $data['connection_id'], 'status' => 'watching', 'last_seen_at' => now(), 'left_at' => null,
                    'requested_at' => null, 'approved_at' => null, 'consented_at' => null, 'camera_requested' => false]);
        });

        return response()->json(['participant' => $participant->only('id', 'connection_id', 'status')]);
    }

    public function state(Request $request, ConnectMeeting $meeting): JsonResponse
    {
        $operator = app(ConnectAccess::class)->canManage($request->user(), $meeting->community);
        if (! $operator) {
            app(ConnectAccess::class)->member($request->user(), $meeting->community);
        }
        $participants = $meeting->participations()->with('user:id,name')->whereNull('left_at')->where('last_seen_at', '>', now()->subSeconds(config('connect.presence_seconds')))->orderBy('requested_at')->get();
        $healthy = app(ConnectAccess::class)->mediaHealthy($meeting);
        $list = $participants->map(fn ($participant) => ['id' => $participant->id, 'name' => $participant->user->name, 'status' => $healthy || ! in_array($participant->status, ['on_air', 'take_pending'], true) ? $participant->status : 'unavailable',
            'camera' => $participant->camera_requested, ...($operator ? ['media_identity' => 'participant:'.$participant->id.':'.$participant->media_generation] : [])]);
        $own = $participants->firstWhere('user_id', $request->user()->id);
        $payload = ['meeting' => $this->meetingPayload($meeting), 'participants' => $list, 'self' => $own ? [...$own->only('id', 'status', 'camera_requested'), 'status' => $list->firstWhere('id', $own->id)['status']] : null,
            'media_configured' => app(ConnectMedia::class)->configured()];
        if ($operator) {
            $payload['commands'] = ConnectProductionCommand::where('meeting_id', $meeting->id)->latest()->limit(5)->get(['id', 'action', 'status', 'failure', 'expires_at']);
        }

        return response()->json($payload)->header('Cache-Control', 'no-store, private');
    }

    public function heartbeat(Request $request, ConnectMeeting $meeting): JsonResponse
    {
        $participant = $this->activeParticipant($request, $meeting);
        abort_unless($participant->last_seen_at?->gt(now()->subSeconds(config('connect.presence_seconds'))), 409, 'Your connection expired. Rejoin and prepare again.');
        $participant->update(['last_seen_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function hand(Request $request, ConnectMeeting $meeting): JsonResponse
    {
        $data = $request->validate(['camera' => ['required', 'boolean']]);
        $participant = $this->activeParticipant($request, $meeting);
        abort_unless($participant->status === 'watching', 409, 'You already have an active contribution request.');
        $changed = ConnectParticipation::whereKey($participant->id)->where('status', 'watching')->whereNull('left_at')->update(['status' => 'requested', 'camera_requested' => $data['camera'], 'requested_at' => now()]);
        abort_unless($changed, 409, 'Your contribution state changed. Review the Meeting.');

        return response()->json(['status' => 'requested']);
    }

    public function approve(Request $request, ConnectMeeting $meeting, ConnectParticipation $participant): JsonResponse
    {
        app(ConnectAccess::class)->manage($request->user(), $meeting->community);
        abort_unless($meeting->status === 'active' && $participant->meeting_id === $meeting->id && ! $participant->left_at, 404);
        $action = $request->validate(['action' => ['required', 'in:approve,deny']])['action'];
        abort_unless($participant->status === 'requested', 409, 'This request has already changed.');
        $changed = ConnectParticipation::whereKey($participant->id)->where('status', 'requested')->whereNull('left_at')->update(['status' => $action === 'approve' ? 'approved' : 'watching', 'approved_at' => $action === 'approve' ? now() : null, 'media_generation' => $action === 'approve' ? (string) Str::uuid() : null, 'consented_at' => null]);
        abort_unless($changed, 409, 'This request has already changed.');
        $participant->refresh();

        return response()->json(['status' => $participant->status]);
    }

    public function ready(Request $request, ConnectMeeting $meeting): JsonResponse
    {
        $participant = $this->activeParticipant($request, $meeting);
        $request->validate(['consent' => ['required', 'accepted']]);
        abort_unless($participant->status === 'approved', 409, 'Wait for approval before preparing your devices.');
        $result = app(ConnectMedia::class)->request('/v1/readiness', ['meeting_id' => $meeting->id, 'generation' => $meeting->generation,
            'identity' => 'participant:'.$participant->id.':'.$participant->media_generation, 'camera' => $participant->camera_requested]);
        abort_unless(($result['ready'] ?? false) === true, 409, 'The media service has not confirmed your device tracks.');
        app(ConnectAccess::class)->member($request->user(), $meeting->community);
        $changed = ConnectParticipation::whereKey($participant->id)->where('status', 'approved')->where('connection_id', $participant->connection_id)
            ->where('media_generation', $participant->media_generation)->whereNull('left_at')
            ->where('last_seen_at', '>', now()->subSeconds(config('connect.presence_seconds')))->update(['status' => 'ready', 'consented_at' => now()]);
        abort_unless($changed, 409, 'Your approval or connection changed during the device check. Prepare again.');

        return response()->json(['status' => 'ready']);
    }

    private function revoke(ConnectMeeting $meeting, ConnectParticipation $participant, bool $allAccess = false): void
    {
        if (app(ConnectMedia::class)->configured()) {
            $result = app(ConnectMedia::class)->request('/v1/revoke', ['meeting_id' => $meeting->id, 'generation' => $meeting->generation,
                'identity' => 'participant:'.$participant->id.':'.$participant->media_generation, 'all_access' => $allAccess,
                'audience_identity' => 'participant:'.$participant->id.':'.$participant->connection_id]);
            abort_unless(($result['revoked'] ?? false) === true, 503, 'Media removal is awaiting confirmation.');
        }
    }

    public function withdraw(Request $request, ConnectMeeting $meeting): JsonResponse
    {
        $participant = $this->activeParticipant($request, $meeting);
        $this->revoke($meeting, $participant);
        DB::transaction(function () use ($meeting, $participant): void {
            ConnectMeeting::lockForUpdate()->findOrFail($meeting->id);
            $participant->refresh();
            if (in_array($participant->status, ['on_air', 'take_pending'], true)) {
                app(ConnectProduction::class)->invalidate($meeting);
                $meeting->increment('revision');
            }
            $participant->update(['status' => 'watching', 'consented_at' => null, 'approved_at' => null, 'requested_at' => null]);
        });

        return response()->json(['status' => 'watching']);
    }

    public function leave(Request $request, ConnectMeeting $meeting): JsonResponse
    {
        $participant = $this->activeParticipant($request, $meeting);
        $this->withdraw($request, $meeting);
        $this->revoke($meeting, $participant, true);
        $participant->update(['left_at' => now()]);

        return response()->json(['left' => true]);
    }
}
