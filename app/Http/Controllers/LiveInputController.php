<?php

namespace App\Http\Controllers;

use App\Events\LiveStateChanged;
use App\Models\LiveInput;
use App\Models\MediaGroup;
use App\Models\StudioInputSession;
use App\Models\StudioState;
use App\StudioInputOwnership;
use App\StudioPictureTransport;
use App\VdoReceiver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LiveInputController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'inputs' => LiveInput::where('user_id', $request->user()->workspaceId())->orderBy('name')->get(),
            'groups' => MediaGroup::where('user_id', $request->user()->workspaceId())->where('kind', 'live_input')->orderBy('name')->get(),
            'prepared_limit' => config('live-inputs.prepared_limit'),
            'media_ready' => app(StudioPictureTransport::class)->configured(),
            'buffer_enabled' => config('live-inputs.buffer_enabled'),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(LiveInput::create([...$this->connection($this->input($request)), 'user_id' => $request->user()->workspaceId()]), 201);
    }

    public function update(Request $request, string $liveInput): JsonResponse
    {
        $data = $this->input($request);
        if (! $request->exists('group_id')) {
            unset($data['group_id']);
        }
        $liveInput = DB::transaction(function () use ($request, $liveInput, $data) {
            $input = LiveInput::where('user_id', $request->user()->workspaceId())->lockForUpdate()->findOrFail($liveInput);
            $data = $this->connection($data, $input);
            if ($data['type'] !== $input->type || $data['receiver_url'] !== $input->receiver_url) {
                abort_if(StudioInputSession::where('live_input_id', $input->id)->exists(), 409, 'Currently Live. Stop or replace this source before changing its connection.');
                abort_if(StudioInputSession::whereJsonContains('prepared_inputs', $input->id)->where('lease_expires_at', '>', now())->exists(), 409, 'Deactivate this input before changing its connection.');
            }
            $input->update($data);

            return $input;
        });

        return response()->json($liveInput);
    }

    public function configuration(Request $request, string $liveInput): JsonResponse
    {
        $liveInput = $this->authorise($request, $liveInput);

        // Setup access is authenticated and workspace-scoped. The normal source
        // list and every public output payload omit this private receiver URL.
        return response()->json(['id' => $liveInput->id, 'type' => $liveInput->type, 'receiver_url' => $liveInput->receiver_url])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function invite(Request $request, string $liveInput): JsonResponse
    {
        $input = $this->authorise($request, $liveInput);
        abort_unless($input->is_phone_camera, 404);
        parse_str(parse_url($input->receiver_url, PHP_URL_QUERY), $query);

        return response()->json(['sender_url' => 'https://vdo.ninja/?push='.$query['view'].'&webcam'])
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    private function connection(array $data, ?LiveInput $existing = null): array
    {
        if ($data['type'] === 'phone') {
            $data['type'] = 'vdo';
            $data['is_phone_camera'] = true;
            $data['receiver_url'] = $existing?->is_phone_camera
                ? $existing->receiver_url
                : app(VdoReceiver::class)->normalise('https://vdo.ninja/?view='.Str::random(40));
        } else {
            // Older editors submit the stored receiver when renaming a source.
            $data['is_phone_camera'] = $existing?->is_phone_camera && $existing->receiver_url === $data['receiver_url'];
        }

        return $data;
    }

    private function input(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::in(['camera', 'vdo', 'phone'])],
            'group_id' => ['nullable', 'uuid', Rule::exists('media_groups', 'id')->where('user_id', $request->user()->workspaceId())->where('kind', 'live_input')],
            'receiver_url' => ['required_if:type,vdo', 'nullable', 'string', 'max:2048', 'prohibited_if:type,camera,phone'],
            'device_id' => ['prohibited'],
        ]);
        unset($data['device_id']);
        $data['group_id'] ??= null;
        $data['receiver_url'] = $data['type'] === 'vdo' ? app(VdoReceiver::class)->normalise($data['receiver_url']) : null;

        return $data;
    }

    public function destroy(Request $request, string $liveInput): JsonResponse
    {
        $liveInput = $this->authorise($request, $liveInput);
        DB::transaction(function () use ($liveInput): void {
            $input = LiveInput::whereKey($liveInput->id)->lockForUpdate()->firstOrFail();
            abort_if(StudioInputSession::where('live_input_id', $input->id)->exists(), 409, 'Currently Live. Stop or replace this source before removing.');
            foreach (StudioInputSession::whereJsonContains('prepared_inputs', $input->id)->lockForUpdate()->get() as $session) {
                app(StudioPictureTransport::class)->revoke($session, $input->id);
                $session->prepared_inputs = array_values(array_diff($session->prepared_inputs ?? [], [$input->id]));
                $session->save();
            }
            $input->delete();
        });

        return response()->json(['ok' => true]);
    }

    public function createGroup(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:160']]);

        return response()->json(MediaGroup::create([...$data, 'kind' => 'live_input', 'user_id' => $request->user()->workspaceId()]), 201);
    }

    public function updateGroup(Request $request, string $mediaGroup): JsonResponse
    {
        $mediaGroup = $this->authoriseGroup($request, $mediaGroup);
        $mediaGroup->update($request->validate(['name' => ['required', 'string', 'max:160']]));

        return response()->json($mediaGroup);
    }

    public function deleteGroup(Request $request, string $mediaGroup): JsonResponse
    {
        $mediaGroup = $this->authoriseGroup($request, $mediaGroup);
        $mediaGroup->delete();

        return response()->json(['ok' => true]);
    }

    private function authorise(Request $request, string $input): LiveInput
    {
        return LiveInput::where('user_id', $request->user()->workspaceId())->findOrFail($input);
    }

    private function authoriseGroup(Request $request, string $group): MediaGroup
    {
        return MediaGroup::where('user_id', $request->user()->workspaceId())->where('kind', 'live_input')->findOrFail($group);
    }

    public function acquire(Request $request, StudioInputOwnership $ownership): JsonResponse
    {
        $data = $request->validate(['client_id' => ['required', 'uuid'], 'takeover' => ['sometimes', 'boolean']]);

        return response()->json($this->lease($ownership->acquire($data['client_id'], $data['takeover'] ?? false)));
    }

    public function renew(Request $request, StudioInputOwnership $ownership): JsonResponse
    {
        $data = $this->leaseInput($request);
        $session = DB::transaction(function () use ($ownership, $data) {
            $session = $ownership->locked($data['client_id'], $data['generation']);
            $session->lease_expires_at = now()->addSeconds(config('live-inputs.lease_seconds'));
            $session->save();
            $state = StudioState::forUser(lock: true);
            $state->revision++;
            $state->save();
            try {
                event(new LiveStateChanged($state->output_token, $state->livePayload()));
            } catch (\Throwable $e) {
                report($e);
            }

            return $session;
        });

        return response()->json($this->lease($session));
    }

    public function release(Request $request, StudioInputOwnership $ownership): JsonResponse
    {
        $data = $this->leaseInput($request);
        DB::transaction(function () use ($ownership, $data): void {
            $session = $ownership->locked($data['client_id'], $data['generation']);
            abort_if($session->live_input_id, 409, 'Take this input off air before releasing capture ownership.');
            foreach ($session->prepared_inputs ?? [] as $id) {
                app(StudioPictureTransport::class)->revoke($session, $id);
            }
            $session->update(['client_id' => null, 'generation' => (string) Str::uuid(), 'lease_expires_at' => null, 'prepared_inputs' => []]);
        });

        return response()->json(['ok' => true]);
    }

    public function prepare(Request $request, StudioInputOwnership $ownership): JsonResponse
    {
        $data = [...$this->leaseInput($request), ...$request->validate(['input_id' => ['required', 'uuid']])];
        $session = DB::transaction(function () use ($request, $ownership, $data) {
            LiveInput::where('user_id', $request->user()->workspaceId())->lockForUpdate()->findOrFail($data['input_id']);
            $session = $ownership->locked($data['client_id'], $data['generation']);
            $limit = filter_var(config('live-inputs.prepared_limit'), FILTER_VALIDATE_INT);
            abort_unless($limit && $limit > 0, 503, 'Configure a tested prepared-input limit before connecting sources.');
            $prepared = array_values(array_unique([...($session->prepared_inputs ?? []), $data['input_id']]));
            abort_if(count($prepared) > $limit, 409, 'Disconnect an inactive input before preparing another source.');
            $session->prepared_inputs = $prepared;
            $session->save();

            return $session;
        });

        return response()->json($this->lease($session));
    }

    public function unprepare(Request $request, StudioInputOwnership $ownership): JsonResponse
    {
        $data = [...$this->leaseInput($request), ...$request->validate(['input_id' => ['required', 'uuid']])];
        $session = DB::transaction(function () use ($ownership, $data) {
            $session = $ownership->locked($data['client_id'], $data['generation']);
            abort_if($session->live_input_id === $data['input_id'], 409, 'Currently Live. Stop or replace this source before disconnecting.');
            app(StudioPictureTransport::class)->revoke($session, $data['input_id']);
            $session->prepared_inputs = array_values(array_diff($session->prepared_inputs ?? [], [$data['input_id']]));
            $session->save();

            return $session;
        });

        return response()->json($this->lease($session));
    }

    private function leaseInput(Request $request): array
    {
        return $request->validate(['client_id' => ['required', 'uuid'], 'generation' => ['required', 'uuid']]);
    }

    private function lease(StudioInputSession $session): array
    {
        return ['generation' => $session->generation, 'expires_at' => $session->lease_expires_at?->toIso8601String(), 'prepared_inputs' => $session->prepared_inputs ?? [], 'live_input_id' => $session->live_input_id, 'media_ready' => app(StudioPictureTransport::class)->configured()];
    }
}
