<?php

namespace App\Http\Controllers;

use App\AdminAudit;
use App\AuthPresentation;
use App\EditorialImage;
use App\LandingContent;
use App\PublicContent;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EditorialMediaController extends Controller
{
    public function store(Request $request, PublicContent $content): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1953.125', 'dimensions:max_width=10000,max_height=10000'], 'slot' => ['required', Rule::in(['cover', 'social', 'body', 'landing', 'auth'])], 'auth_key' => ['required_if:slot,auth', 'nullable', Rule::in(array_keys(AuthPresentation::SLOTS))], 'block_id' => ['required_if:slot,body', 'nullable', 'uuid'], 'landing_key' => ['required_if:slot,landing', 'nullable', Rule::in(app(LandingContent::class)->imageKeys())]], ['image.max' => 'Choose a JPG, PNG or WebP image of 2 MB (2,000,000 bytes) or less.']);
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

        $asset = ['id' => $id, 'url' => $content->assetUrl($id, true), 'slot' => $data['slot'], 'auth_key' => $data['auth_key'] ?? null, 'landing_key' => $data['landing_key'] ?? null, 'block_id' => $data['block_id'] ?? null];
        if ($request->wantsJson()) {
            return response()->json($asset, 201);
        }

        return back()->with('editorial_upload', $asset)->with('status', 'Editorial image uploaded. Add alternative text, then save the draft.');
    }

    public function show(Request $request, string $asset, PublicContent $content): StreamedResponse
    {
        $record = DB::table('editorial_assets')->find($asset);
        abort_unless($record, 404);
        if (! $request->routeIs('admin.content.media.show')) {
            $used = DB::table('content_entries')->whereNotNull('published')->whereIn('status', ['published', 'scheduled'])->where('published_at', '<=', now())
                ->where(fn ($query) => $query->where('published->cover_image_id', $asset)->orWhere('published->social_image_id', $asset)
                    ->orWhere(function ($images) use ($asset) {
                        foreach (app(LandingContent::class)->imageKeys() as $key) {
                            $images->orWhere('published->landing_images->'.$key.'->asset_id', $asset);
                        }
                    })->orWhere(function (Builder $auth) use ($asset): void {
                        $auth->where('kind', 'page')->where('published_slug', AuthPresentation::SLUG)->where(function (Builder $images) use ($asset): void {
                            foreach (AuthPresentation::SLOTS as $slot => $label) {
                                $images->orWhere('published->auth_images->'.$slot.'->asset_id', $asset);
                            }
                        });
                    }))->exists();
            if (! $used) {
                $used = $content->published('post')->where('published', 'like', '%'.$asset.'%')->get(['published'])
                    ->contains(function ($entry) use ($asset, $content): bool {
                        foreach ($content->decode($entry->published)['body_blocks'] ?? [] as $block) {
                            if (($block['type'] ?? '') === 'image' && ($block['asset_id'] ?? '') === $asset) {
                                return true;
                            }
                        }

                        return false;
                    });
            }
            abort_unless($used, 404);
        }
        abort_unless(Storage::disk('local')->exists($record->path), 404);

        $disk = Storage::disk('local');
        $path = $record->path;
        $mime = $record->content_type;
        $public = ! $request->routeIs('admin.content.media.show');
        $width = $request->integer('w', 960);
        if ($public && in_array($width, EditorialImage::WIDTHS, true) && ($request->query('w') || str_contains($request->header('Accept', ''), 'image/webp'))) {
            $original = $disk->path($path);
            if (app(EditorialImage::class)->rendition($original, $width)) {
                $path .= '.'.$width.'.webp';
                $mime = 'image/webp';
            }
        }
        $response = $disk->response($path, null, ['Content-Type' => $mime, 'Cache-Control' => $public ? 'private, no-cache' : 'no-store', 'Vary' => 'Accept', 'X-Content-Type-Options' => 'nosniff']);
        if ($public) {
            $response->setEtag(hash('sha256', $path));
            $response->isNotModified($request);
        }

        return $response;
    }
}
