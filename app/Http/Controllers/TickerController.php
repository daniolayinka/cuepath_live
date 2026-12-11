<?php

namespace App\Http\Controllers;

use App\Events\LiveStateChanged;
use App\Models\StudioState;
use App\Models\TickerGroup;
use App\PreviewComposition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TickerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(TickerGroup::where('user_id', $request->user()->workspaceId())->latest('updated_at')->get());
    }

    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'messages' => ['present', 'array', 'max:50'],
            'messages.*.id' => ['required', 'uuid', 'distinct'],
            'messages.*.body' => ['required', 'string', 'max:1000'],
            'config' => ['required', 'array'],
            'config.speed' => ['required', 'integer', 'between:30,200'],
            'config.direction' => ['required', Rule::in(['left', 'right'])],
            'config.position' => ['required', Rule::in(['top', 'bottom'])],
            'config.loop' => ['required', 'boolean'],
            'config.background' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'config.foreground' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'config.font_size' => ['required', 'integer', 'between:24,80'],
            'config.font_family' => ['required', Rule::in(['Arial', 'Verdana', 'Georgia', 'Trebuchet MS'])],
        ];
    }

    private function authorizeGroup(Request $request, TickerGroup $group): void
    {
        abort_unless($group->user_id === $request->user()->workspaceId(), 404);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());

        return response()->json(TickerGroup::create([...$data, 'user_id' => $request->user()->workspaceId()]), 201);
    }

    public function update(Request $request, TickerGroup $tickerGroup): JsonResponse
    {
        $this->authorizeGroup($request, $tickerGroup);
        $data = $request->validate([...$this->rules(), 'revision' => ['required', 'integer', 'min:1']]);
        $group = DB::transaction(function () use ($tickerGroup, $data): TickerGroup {
            $group = TickerGroup::lockForUpdate()->findOrFail($tickerGroup->id);
            abort_unless($group->revision === (int) $data['revision'], 409, 'This group changed in another session. Your draft is kept; reopen the group to load the saved version.');
            $group->update([...$data, 'revision' => $group->revision + 1]);

            return $group;
        });

        return response()->json($group);
    }

    public function updateAppearance(Request $request, TickerGroup $tickerGroup): JsonResponse
    {
        $this->authorizeGroup($request, $tickerGroup);
        $data = $request->validate(collect($this->rules())->filter(fn ($rules, $key) => $key === 'config' || str_starts_with($key, 'config.'))->all() + ['revision' => ['required', 'integer', 'min:1']]);
        $group = DB::transaction(function () use ($tickerGroup, $data): TickerGroup {
            $group = TickerGroup::lockForUpdate()->findOrFail($tickerGroup->id);
            abort_unless($group->revision === (int) $data['revision'], 409, 'This group changed. Reopen it before saving settings.');
            $group->update([...$data, 'revision' => $group->revision + 1]);

            return $group;
        });

        return response()->json($group);
    }

    public function updateContent(Request $request, TickerGroup $tickerGroup): JsonResponse
    {
        $this->authorizeGroup($request, $tickerGroup);
        $data = $request->validate(collect($this->rules())->filter(fn ($rules, $key) => $key === 'name' || str_starts_with($key, 'messages'))->all() + ['revision' => ['required', 'integer', 'min:1']]);
        $group = DB::transaction(function () use ($tickerGroup, $data): TickerGroup {
            $group = TickerGroup::lockForUpdate()->findOrFail($tickerGroup->id);
            abort_unless($group->revision === (int) $data['revision'], 409, 'This group changed. Your draft is kept; reopen the group to load its saved version.');
            $group->update([...$data, 'revision' => $group->revision + 1]);

            return $group;
        });

        return response()->json($group);
    }

    public function destroy(Request $request, TickerGroup $tickerGroup): JsonResponse
    {
        $this->authorizeGroup($request, $tickerGroup);
        $tickerGroup->delete();

        return response()->json(['ok' => true]);
    }

    public function publish(Request $request): JsonResponse
    {
        $data = $request->validate(['group_id' => ['required', 'uuid'], 'revision' => ['required', 'integer'], 'text_width' => ['required', 'numeric', 'between:1,5000000']]);
        $group = TickerGroup::findOrFail($data['group_id']);
        $this->authorizeGroup($request, $group);
        abort_unless($group->revision === (int) $data['revision'], 409, 'This group changed. Reopen it before sending it live.');
        abort_unless(count($group->messages) > 0, 422, 'Add a message before sending this ticker live.');
        $state = DB::transaction(function () use ($group, $data, $request): StudioState {
            $state = StudioState::forUser(lock: true);
            $state->ticker = ['group_id' => $group->id, 'name' => $group->name, 'messages' => $group->messages, 'config' => $group->config, 'text_width' => $data['text_width'], 'offset' => 0, 'anchor_at' => (int) round(microtime(true) * 1000), 'playing' => true, 'playback_id' => (string) Str::uuid()];
            app(PreviewComposition::class)->apply($request, $state);
            $state->revision++;
            $state->save();

            return $state;
        });

        return $this->changed($state);
    }

    public function control(Request $request): JsonResponse
    {
        $data = $request->validate(['playback_id' => ['required', 'uuid'], 'action' => ['required', Rule::in(['pause', 'play'])]]);
        $state = DB::transaction(function () use ($data): StudioState {
            $state = StudioState::forUser(lock: true);
            $ticker = $state->ticker;
            abort_unless($ticker && $ticker['playback_id'] === $data['playback_id'], 409, 'The live ticker changed. Refresh its controls.');
            $now = (int) round(microtime(true) * 1000);
            $distance = 1920 + $ticker['text_width'] + 96;
            $offset = $ticker['offset'] + ($ticker['playing'] ? max(0, $now - $ticker['anchor_at']) / 1000 * $ticker['config']['speed'] : 0);
            $offset = $ticker['config']['loop'] ? fmod($offset, $distance) : min($offset, $distance);
            if ($data['action'] === 'play' && $offset >= $distance) {
                $offset = 0;
            }
            $state->ticker = [...$ticker, 'offset' => $offset, 'anchor_at' => $now, 'playing' => $data['action'] === 'play'];
            $state->revision++;
            $state->save();

            return $state;
        });

        return $this->changed($state);
    }

    public function stop(): JsonResponse
    {
        $state = DB::transaction(function (): StudioState {
            $state = StudioState::forUser(lock: true);
            $state->ticker = null;
            $state->revision++;
            $state->save();

            return $state;
        });

        return $this->changed($state);
    }

    private function changed(StudioState $state): JsonResponse
    {
        try {
            event(new LiveStateChanged($state->output_token, $state->livePayload()));
        } catch (\Throwable $exception) {
            report($exception);
        }

        return response()->json($state->livePayload());
    }
}
