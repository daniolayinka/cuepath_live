<?php

namespace App\Jobs;

use App\Models\MediaAsset;
use App\Models\User;
use App\WordPresentation;
use App\WordSlideDocument;
use App\WorkspaceAccess;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ConvertWordSlides implements ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    public int $tries = 20;

    public function __construct(public string $assetId, public int $workspaceId)
    {
        $this->onConnection(config('word-slides.queue_connection'));
        $this->onQueue(config('word-slides.queue'));
    }

    public function handle(WordSlideDocument $extractor, WordPresentation $presentations): void
    {
        $directory = storage_path('app/private/word-slides/'.$this->assetId);
        $asset = MediaAsset::where('kind', 'presentation')->where('source', 'native')->find($this->assetId);
        if (! $asset || $asset->status !== 'processing') {
            File::deleteDirectory($directory);

            return;
        }
        $lock = Cache::store('database')->lock('word-slides.conversion', 75);
        if (! $lock->get()) {
            $this->release(10);

            return;
        }
        try {
            $owner = User::findOrFail($asset->user_id);
            app(WorkspaceAccess::class)->requireFeature($owner, 'file');
            $document = $extractor->extract($directory.'/source.docx', $directory.'/images', ['max_images' => 2000, 'max_image_bytes' => config('word-slides.max_image_bytes')]);
            abort_if(count($document['issues']), 422, 'Review the Word document before converting: '.implode('; ', $document['issues']).'. No content has been silently omitted.');
            abort_unless(! count($document['images']) || (extension_loaded('gd') && function_exists('imagewebp')), 503, 'The server needs GD with WebP support to optimise document images.');
            $notes = [];
            $metadata = $presentations->compose($document['blocks'], $asset->metadata, $asset->title, $notes);
            $metadata['revision'] = (string) Str::uuid();
            $metadata['assets'] = [];
            foreach ($document['images'] as $ref => $image) {
                $path = $image['path'];
                $mime = $image['mime'];
                $orientation = $mime === 'image/jpeg' && function_exists('exif_read_data') ? (@exif_read_data($path)['Orientation'] ?? 1) : 1;
                $canPreserveOrientation = $mime !== 'image/jpeg' || (function_exists('exif_read_data') && $orientation === 1);
                if ($canPreserveOrientation && extension_loaded('gd') && function_exists('imagewebp')) {
                    $bitmap = @imagecreatefromstring(File::get($path));
                    if ($bitmap) {
                        $ratio = min(1, 1920 / max(imagesx($bitmap), imagesy($bitmap)));
                        $scaled = imagescale($bitmap, max(1, (int) round(imagesx($bitmap) * $ratio)), max(1, (int) round(imagesy($bitmap) * $ratio)));
                        if ($scaled) {
                            imagealphablending($scaled, false);
                            imagesavealpha($scaled, true);
                            $optimised = $path.'.webp';
                            if (imagewebp($scaled, $optimised, 82) && filesize($optimised) < filesize($path)) {
                                $path = $optimised;
                                $mime = 'image/webp';
                            }
                            imagedestroy($scaled);
                        }
                        imagedestroy($bitmap);
                    }
                }
                abort_unless(Storage::disk('r2')->put('workspaces/'.$asset->user_id.'/presentations/'.$asset->id.'/'.$ref, File::get($path), ['ContentType' => $mime]), 503, 'The presentation image could not be stored.');
                $dimensions = getimagesize($path);
                $metadata['assets'][$ref] = ['mime' => $mime, 'size' => filesize($path), 'width' => $dimensions[0], 'height' => $dimensions[1]];
            }
            DB::transaction(function () use ($asset, $metadata, $owner, $notes): void {
                User::whereKey($owner->id)->lockForUpdate()->firstOrFail();
                $current = MediaAsset::lockForUpdate()->find($asset->id);
                abort_unless($current && $current->status === 'processing', 409, 'Conversion was cancelled.');
                $size = strlen(json_encode($notes, JSON_THROW_ON_ERROR)) + strlen(json_encode($metadata, JSON_THROW_ON_ERROR)) + array_sum(array_column($metadata['assets'], 'size'));
                $access = app(WorkspaceAccess::class);
                abort_if($access->usedStorage($owner) - $current->size + $size > $access->storageLimit($owner), 422, 'Your workspace storage allowance has been reached.');
                $current->update(['title' => mb_substr($metadata['title'], 0, 160), 'status' => 'review', 'presenter_notes' => $notes, 'metadata' => $metadata, 'size' => $size]);
            });
        } catch (Throwable $exception) {
            $this->failed($exception);
        } finally {
            $lock->release();
            File::deleteDirectory($directory);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $asset = MediaAsset::find($this->assetId);
        if ($asset && $asset->source === 'native' && $asset->status === 'processing') {
            $message = $exception instanceof HttpExceptionInterface && in_array($exception->getStatusCode(), [409, 422, 503], true) ? $exception->getMessage() : 'Conversion failed. Check the document and try a fresh upload.';
            if ($exception instanceof ValidationException) {
                $message = implode(' ', Arr::flatten($exception->errors()));
            }
            if ($exception && ! ($exception instanceof ValidationException) && ! ($exception instanceof HttpExceptionInterface)) {
                report($exception);
            }
            $asset->update(['status' => 'failed', 'metadata' => ['error' => $message], 'size' => 0]);
        }
        if (! $asset || ! in_array($asset->fresh()?->status, ['review', 'ready'], true)) {
            Storage::disk('r2')->deleteDirectory('workspaces/'.$this->workspaceId.'/presentations/'.$this->assetId);
        }
        File::deleteDirectory(storage_path('app/private/word-slides/'.$this->assetId));
    }
}
