<?php

namespace App\Http\Controllers;

use App\Events\LiveStateChanged;
use App\Models\LogoAsset;
use App\Models\StudioState;
use App\Models\TranscriptEntry;
use App\Models\TranscriptGroup;
use App\PreviewComposition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TranscriptController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $groups = TranscriptGroup::where('user_id', $request->user()->workspaceId())->with('entries')->latest('updated_at')->get();
        $captures = DB::table('transcript_captures')->join('users', 'users.id', '=', 'transcript_captures.user_id')->whereIn('group_id', $groups->modelKeys())->where('expires_at', '>', now())->get(['group_id', 'user_id', 'users.name', 'expires_at'])->keyBy('group_id');
        foreach ($groups as $group) {
            $group->setAttribute('capture', $captures->get($group->id));
        }

        return response()->json($groups)->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:160']]);
        $group = TranscriptGroup::create([...$data, 'user_id' => $request->user()->workspaceId()]);

        return response()->json($group->load('entries'), 201);
    }

    public function update(Request $request, TranscriptGroup $transcriptGroup): JsonResponse
    {
        $this->authorizeGroup($request, $transcriptGroup);
        $transcriptGroup->update($request->validate(['name' => ['sometimes', 'required', 'string', 'max:160'], ...$this->designRules(false)]));

        return response()->json($transcriptGroup);
    }

    public function destroy(Request $request, TranscriptGroup $transcriptGroup): Response
    {
        $this->authorizeGroup($request, $transcriptGroup);
        abort_if(DB::table('transcript_captures')->where('group_id', $transcriptGroup->id)->where('expires_at', '>', now())->exists(), 409, 'Stop the active transcription before deleting this group.');
        $transcriptGroup->delete();

        return response()->noContent();
    }

    public function append(Request $request, TranscriptGroup $transcriptGroup): JsonResponse
    {
        $this->authorizeGroup($request, $transcriptGroup);
        $data = $request->validate([
            'entries' => ['required', 'array', 'min:1', 'max:50'],
            'entries.*.id' => ['required', 'uuid', 'distinct'],
            'entries.*.capture_id' => ['sometimes', 'nullable', 'uuid'],
            'entries.*.session_id' => ['required', 'uuid'],
            'entries.*.sequence' => ['required', 'integer', 'min:0', 'max:1000000'],
            'entries.*.body' => ['required', 'string', 'max:20000'],
            'entries.*.language' => ['required', 'string', 'max:20'],
            'entries.*.captured_at' => ['required', 'date'],
        ]);
        DB::transaction(function () use ($data, $transcriptGroup, $request): void {
            TranscriptGroup::lockForUpdate()->findOrFail($transcriptGroup->id);
            $capture = DB::table('transcript_captures')->where('group_id', $transcriptGroup->id)->where('expires_at', '>', now())->first();
            foreach ($data['entries'] as $entry) {
                abort_if($capture && ($capture->user_id !== $request->user()->id || $capture->client_id !== ($entry['capture_id'] ?? null)), 409, 'Another microphone session is using this group.');
                unset($entry['capture_id']);
                // Replayed requests must never overwrite reviewed text or cross group boundaries.
                abort_if(TranscriptEntry::whereKey($entry['id'])->where('transcript_group_id', '!=', $transcriptGroup->id)->exists(), 409);
                $transcriptGroup->entries()->firstOrCreate(['id' => $entry['id']], $entry);
            }
            $transcriptGroup->touch();
        });

        return response()->json(['saved' => array_column($data['entries'], 'id')]);
    }

    public function capture(Request $request, TranscriptGroup $transcriptGroup): JsonResponse
    {
        $this->authorizeGroup($request, $transcriptGroup);
        $data = $request->validate(['client_id' => ['required', 'uuid']]);
        DB::transaction(function () use ($request, $transcriptGroup, $data): void {
            TranscriptGroup::lockForUpdate()->findOrFail($transcriptGroup->id);
            $capture = DB::table('transcript_captures')->where('group_id', $transcriptGroup->id)->where('expires_at', '>', now())->first();
            abort_if($capture && ($capture->user_id !== $request->user()->id || $capture->client_id !== $data['client_id']), 409, 'Someone is already transcribing into this group. Create or choose another group.');
            DB::table('transcript_captures')->updateOrInsert(['group_id' => $transcriptGroup->id], ['user_id' => $request->user()->id, 'client_id' => $data['client_id'], 'expires_at' => now()->addSeconds(90)]);
        });

        return response()->json(['ok' => true]);
    }

    public function release(Request $request, TranscriptGroup $transcriptGroup): JsonResponse
    {
        $this->authorizeGroup($request, $transcriptGroup);
        $data = $request->validate(['client_id' => ['required', 'uuid']]);
        DB::table('transcript_captures')->where('group_id', $transcriptGroup->id)->where('user_id', $request->user()->id)->where('client_id', $data['client_id'])->delete();

        return response()->json(['ok' => true]);
    }

    public function edit(Request $request, TranscriptEntry $transcriptEntry): JsonResponse
    {
        $this->authorizeGroup($request, TranscriptGroup::findOrFail($transcriptEntry->transcript_group_id));
        $transcriptEntry->update($request->validate(['body' => ['required', 'string', 'max:20000']]));

        return response()->json($transcriptEntry);
    }

    public function merge(Request $request, TranscriptEntry $transcriptEntry): JsonResponse
    {
        $this->authorizeGroup($request, TranscriptGroup::findOrFail($transcriptEntry->transcript_group_id));
        $data = $request->validate(['previous_id' => ['required', 'uuid', 'different:id']]);
        abort_if($data['previous_id'] === $transcriptEntry->id, 422);
        $merged = DB::transaction(function () use ($data, $transcriptEntry): TranscriptEntry {
            $previous = TranscriptEntry::where('transcript_group_id', $transcriptEntry->transcript_group_id)->lockForUpdate()->findOrFail($data['previous_id']);
            $current = TranscriptEntry::lockForUpdate()->findOrFail($transcriptEntry->id);
            $body = trim($previous->body).' '.trim($current->body);
            abort_if(mb_strlen($body) > 20000, 422, 'The merged paragraph is too long.');
            $previous->update(['body' => $body]);
            $current->delete();

            return $previous;
        });

        return response()->json($merged);
    }

    public function remove(Request $request, TranscriptEntry $transcriptEntry): Response
    {
        $this->authorizeGroup($request, TranscriptGroup::findOrFail($transcriptEntry->transcript_group_id));
        $transcriptEntry->delete();

        return response()->noContent();
    }

    public function publish(Request $request, TranscriptEntry $transcriptEntry): JsonResponse
    {
        $group = TranscriptGroup::findOrFail($transcriptEntry->transcript_group_id);
        $this->authorizeGroup($request, $group);
        $data = $request->validate($this->designRules(true));
        abort_if(trim($transcriptEntry->body) === '', 422, 'Add paragraph text before sending to Live.');
        $config = $data['config'];
        $state = DB::transaction(function () use ($group, $config, $transcriptEntry, $request): StudioState {
            $group->update(['config' => $config]);
            $state = StudioState::forUser(lock: true);
            $logo = LogoAsset::workspaceSelection($request->user());
            $config['logo_id'] = $logo?->id;
            $state->snapshot = ['kind' => 'transcribe', ...$config, 'body' => $transcriptEntry->body, 'reference' => '', 'entry_id' => $transcriptEntry->id, 'logo_url' => $logo?->url];
            app(PreviewComposition::class)->apply($request, $state);
            $state->openOutputsForLive();
            $state->revision++;
            $state->save();

            return $state;
        });
        try {
            event(new LiveStateChanged($state->output_token, $state->livePayload()));
        } catch (\Throwable $exception) {
            report($exception);
        }

        return response()->json($state->livePayload());
    }

    private function designRules(bool $required): array
    {
        return [
            'config' => [$required ? 'required' : 'sometimes', 'array:layout,background,foreground,accent,logo_id,font_size,bold,italic,text_align,transparent'],
            'config.layout' => ['required_with:config', Rule::in(['full', 'left', 'right', 'quarter'])],
            'config.background' => ['required_with:config', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'config.foreground' => ['required_with:config', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'config.accent' => ['required_with:config', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'config.logo_id' => ['nullable', 'integer', Rule::exists('logo_assets', 'id')->where('user_id', auth()->user()->workspaceId())],
            'config.transparent' => ['sometimes', 'boolean'], 'config.bold' => ['sometimes', 'boolean'], 'config.italic' => ['sometimes', 'boolean'], 'config.text_align' => ['sometimes', Rule::in(['left', 'center', 'right'])],
            'config.font_size' => ['required_with:config', 'integer', 'between:30,110'],
        ];
    }

    private function authorizeGroup(Request $request, TranscriptGroup $group): void
    {
        abort_unless($group->user_id === $request->user()->workspaceId(), 404);
    }
}
