<?php

namespace App\Http\Controllers;

use App\AdminAudit;
use App\PublicContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EditorialMediaController extends Controller
{
    public function store(Request $request, PublicContent $content): RedirectResponse
    {
        $data = $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=10000,max_height=10000'], 'slot' => ['required', Rule::in(['cover', 'social', 'body'])], 'block_id' => ['required_if:slot,body', 'nullable', 'uuid']]);
        $id = Str::uuid()->toString();
        $file = $request->file('image');
        $extension = match ($file->getMimeType()) {
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', default => abort(422)
        };
        $path = $file->storeAs('editorial', $id.'.'.$extension, 'local');
        abort_unless(is_string($path), 500);
        try {
            DB::transaction(function () use ($request, $file, $id, $path): void {
                DB::table('editorial_assets')->insert(['id' => $id, 'uploaded_by' => $request->user()->id, 'path' => $path,
                    'content_type' => $file->getMimeType(), 'size' => $file->getSize(), 'created_at' => now()]);
                AdminAudit::record($request->user()->id, 'content.media.upload', details: ['asset_id' => $id]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return back()->with('editorial_upload', ['id' => $id, 'url' => $content->assetUrl($id, true), 'slot' => $data['slot'], 'block_id' => $data['block_id'] ?? null])->with('status', 'Editorial image uploaded. Add alternative text, then save the draft.');
    }

    public function show(Request $request, string $asset, PublicContent $content): StreamedResponse
    {
        $record = DB::table('editorial_assets')->find($asset);
        abort_unless($record, 404);
        if (! $request->routeIs('admin.content.media.show')) {
            $used = DB::table('content_entries')->whereNotNull('published')->whereIn('status', ['published', 'scheduled'])->where('published_at', '<=', now())
                ->where(fn ($query) => $query->where('published->cover_image_id', $asset)->orWhere('published->social_image_id', $asset)->orWhereJsonContains('published->body_blocks', [['type' => 'image', 'asset_id' => $asset]]))->exists();
            abort_unless($used, 404);
        }
        abort_unless(Storage::disk('local')->exists($record->path), 404);

        return Storage::disk('local')->response($record->path, null, ['Content-Type' => $record->content_type, 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
