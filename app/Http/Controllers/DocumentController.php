<?php

namespace App\Http\Controllers;

use App\DocumentPages;
use App\Models\MediaAsset;
use App\Models\User;
use App\R2MediaStorage;
use App\WorkspaceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\Process\Process;
use ZipArchive;

class DocumentController extends Controller
{
    public function store(Request $request, R2MediaStorage $storage, DocumentPages $pages): JsonResponse
    {
        app(WorkspaceAccess::class)->requireFeature($request->user(), 'file');
        abort_unless($storage->configured(), 503, 'Document storage is not connected yet.');
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:160'],
            'document' => ['required', 'file', 'max:'.config('documents.max_upload_kb'), 'extensions:pdf,pptx,docx'],
            'group_id' => ['required', 'uuid', Rule::exists('media_groups', 'id')->where('user_id', $request->user()->workspaceId())->where('kind', 'file')],
            'font_size' => ['sometimes', 'integer', 'between:32,88'],
        ]);
        $file = $request->file('document');
        $extension = strtolower($file->getClientOriginalExtension());
        $directory = storage_path('app/private/conversions/'.Str::uuid());
        File::ensureDirectoryExists($directory, 0700);
        $asset = null;
        $conversionLock = null;
        try {
            $source = $directory.'/source.'.$extension;
            File::copy($file->getRealPath(), $source);
            $metadata = ['original_format' => $extension];
            if ($extension === 'docx') {
                $metadata = [...$metadata, ...$pages->docx($source, $data['font_size'] ?? 52)];
                $kind = 'docx';
                $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
            } else {
                if ($extension === 'pptx') {
                    $zip = new ZipArchive;
                    abort_unless($zip->open($source) === true, 422, 'Choose a valid PPTX.');
                    try {
                        $size = 0;
                        abort_if($zip->numFiles > 4000, 422, 'The presentation has too many embedded files.');
                        for ($i = 0; $i < $zip->numFiles; $i++) {
                            $entry = $zip->statIndex($i);
                            $size += $entry['size'];
                            abort_if(str_contains($entry['name'], '../') || $entry['size'] > 30000000 || preg_match('~^ppt/(activeX|embeddings)/~i', $entry['name']), 422, 'Embedded active objects are not supported. Export this presentation as PDF.');
                            if (preg_match('/\.(xml|rels)$/i', $entry['name'])) {
                                $xml = $zip->getFromIndex($i);
                                abort_if(str_contains(strtoupper($xml), '<!DOCTYPE') || str_contains(strtoupper($xml), '<!ENTITY') || preg_match('/TargetMode\s*=\s*[\'"]External[\'"]/i', $xml), 422, 'External document resources are not supported. Embed the resources or export as PDF.');
                            }
                            abort_if(preg_match('/\.svg$/i', $entry['name']), 422, 'Export presentations with SVG images as PDF before uploading.');
                            abort_if($size > 150000000, 422, 'The presentation is too large to convert.');
                        }
                        abort_unless($zip->locateName('ppt/presentation.xml') !== false, 422, 'Choose a valid PPTX.');
                        abort_if($zip->locateName('ppt/vbaProject.bin') !== false, 422, 'Macro-enabled presentations are not supported.');
                    } finally {
                        $zip->close();
                    }
                    $binary = config('documents.libreoffice');
                    abort_unless(is_executable($binary), 503, 'PowerPoint conversion is not installed on this server yet.');
                    $conversionLock = Cache::lock('documents.powerpoint-conversion', 120);
                    abort_unless($conversionLock->get(), 429, 'Another presentation is being prepared. Please try again shortly.');
                    $profile = $directory.'/profile';
                    File::ensureDirectoryExists($profile.'/user', 0700);
                    File::put($profile.'/user/registrymodifications.xcu', '<?xml version="1.0"?><oor:items xmlns:oor="http://openoffice.org/2001/registry"><item oor:path="/org.openoffice.Office.Common/Security/Scripting"><prop oor:name="MacroSecurityLevel" oor:op="fuse"><value>3</value></prop></item><item oor:path="/org.openoffice.Office.Common/Security/Scripting"><prop oor:name="DisableMacrosExecution" oor:op="fuse"><value>true</value></prop></item></oor:items>');
                    $process = new Process([$binary, '-env:UserInstallation=file://'.$profile, '--headless', '--nologo', '--nodefault', '--norestore', '--convert-to', 'pdf:impress_pdf_Export', '--outdir', $directory, $source]);
                    $process->setTimeout(90);
                    $process->run();
                    abort_unless($process->isSuccessful() && is_file($directory.'/source.pdf'), 422, 'PowerPoint conversion failed. Try exporting the presentation as PDF.');
                    $source = $directory.'/source.pdf';
                }
                abort_unless(str_starts_with(file_get_contents($source, false, null, 0, 5), '%PDF-'), 422, 'Choose a valid PDF document.');
                abort_unless(is_executable(config('documents.pdfinfo')), 503, 'PDF page inspection is not installed on this server yet.');
                $info = new Process([config('documents.pdfinfo'), $source]);
                $info->setTimeout(15);
                $info->run();
                abort_unless($info->isSuccessful() && preg_match('/^Pages:\s+(\d+)/m', $info->getOutput(), $count), 422, 'Could not read this PDF. Use an unlocked, valid document.');
                abort_unless((int) $count[1] > 0 && (int) $count[1] <= 500, 422, 'Documents can have up to 500 pages.');
                $metadata['pages'] = (int) $count[1];
                $kind = 'pdf';
                $mime = 'application/pdf';
            }
            $size = filesize($source);
            $asset = DB::transaction(function () use ($request, $data, $kind, $mime, $metadata, $size, $file): MediaAsset {
                User::whereKey($request->user()->workspaceId())->lockForUpdate()->firstOrFail();
                $access = app(WorkspaceAccess::class);
                abort_if($access->usedStorage($request->user()) + $size > $access->storageLimit($request->user()), 422, 'Your workspace storage allowance has been reached.');
                $asset = MediaAsset::create(['user_id' => $request->user()->workspaceId(), 'group_id' => $data['group_id'], 'title' => $data['title'] ?? Str::limit($file->getClientOriginalName(), 160, ''), 'kind' => $kind, 'source' => 'r2', 'status' => 'uploading', 'size' => $size, 'content_type' => $mime, 'metadata' => $metadata]);
                $asset->update(['path' => 'workspaces/'.$request->user()->workspaceId().'/documents/'.$asset->id.($kind === 'pdf' ? '.pdf' : '.docx')]);

                return $asset;
            });
            $stream = fopen($source, 'rb');
            try {
                Storage::disk('r2')->put($asset->path, $stream, ['ContentType' => $mime]);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
            $asset->update(['status' => 'ready']);

            return response()->json($asset, 201);
        } catch (\Throwable $exception) {
            if ($asset) {
                try {
                    Storage::disk('r2')->delete($asset->path);
                } catch (\Throwable) {
                }
                $asset->delete();
            }
            throw $exception;
        } finally {
            $conversionLock?->release();
            File::deleteDirectory($directory);
        }
    }

    public function resize(Request $request, MediaAsset $mediaAsset, DocumentPages $pages): JsonResponse
    {
        app(WorkspaceAccess::class)->requireFeature($request->user(), 'file');
        abort_unless($mediaAsset->user_id === $request->user()->workspaceId() && $mediaAsset->kind === 'docx' && $mediaAsset->status === 'ready', 404);
        $data = $request->validate(['font_size' => ['required', 'integer', 'between:32,88']]);
        $mediaAsset->update(['metadata' => [...$mediaAsset->metadata, ...$pages->paginate($mediaAsset->metadata['text'], $data['font_size'])]]);

        return response()->json($mediaAsset);
    }
}
