<?php

namespace App\Http\Controllers;

use App\BibleApi;
use App\Events\LiveStateChanged;
use App\Http\Requests\BibleSelectionRequest;
use App\Models\StudioState;
use App\PreviewComposition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BibleController extends Controller
{
    public function translations(BibleApi $bible): JsonResponse
    {
        return response()->json($bible->translations());
    }

    public function prepareEditions(Request $request): JsonResponse
    {
        $data = $request->validate([
            'translation' => ['required', Rule::in(BibleApi::codes())],
            'second_translation' => ['present', 'nullable', 'different:translation', Rule::in(BibleApi::codes())],
        ]);
        $editions = array_values(array_filter([$data['translation'], $data['second_translation']]));
        StudioState::forUser()->update(['prepared_bible_editions' => $editions]);

        return response()->json(['editions' => $editions]);
    }

    public function books(Request $request, BibleApi $bible): JsonResponse
    {
        $data = $request->validate(['translation' => ['required', Rule::in(BibleApi::codes())]]);

        return response()->json($bible->books($data['translation']));
    }

    public function chapter(Request $request, BibleApi $bible): JsonResponse
    {
        $data = $request->validate(['translation' => ['required', Rule::in(BibleApi::codes())], 'book' => ['required', 'regex:/^[A-Z0-9]{3}$/'], 'chapter' => ['required', 'regex:/^[A-Z0-9]{3}\.\d{1,3}$/']]);

        return response()->json($bible->chapter(...$data));
    }

    private function selection(BibleSelectionRequest $request): array
    {
        $selection = $request->validated();
        $selection['config'] = StudioState::worshipAppearance($request->user(), $selection['config']);

        return $selection;
    }

    public function preview(BibleSelectionRequest $request, BibleApi $bible): JsonResponse
    {
        return response()->json(['slides' => $bible->slides($this->selection($request))]);
    }

    public function publish(BibleSelectionRequest $request, BibleApi $bible): JsonResponse
    {
        $slides = $bible->slides($this->selection($request));
        $snapshot = $slides[$request->integer('slide_index')] ?? null;
        if (! $snapshot) {
            throw ValidationException::withMessages(['slide_index' => 'Select an available Bible slide.']);
        }
        $state = DB::transaction(function () use ($snapshot, $request) {
            $state = StudioState::forUser(lock: true);
            $state->snapshot = $snapshot;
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
}
