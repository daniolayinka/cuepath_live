<?php

namespace App\Console\Commands;

use App\Jobs\ConvertWordSlides;
use App\Models\MediaAsset;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class CleanupWordSlides extends Command
{
    protected $signature = 'word-slides:cleanup';

    protected $description = 'Expire abandoned Word conversion sources and failed conversion images';

    public function handle(): int
    {
        $cutoff = now()->subHours(config('word-slides.temporary_hours'));
        MediaAsset::where('kind', 'presentation')->where('source', 'native')->where('status', 'processing')->where('updated_at', '<', $cutoff)->each(function (MediaAsset $asset): void {
            (new ConvertWordSlides($asset->id, $asset->user_id))->failed(null);
        });
        MediaAsset::where('kind', 'presentation')->where('source', 'native')->where('status', 'failed')->each(function (MediaAsset $asset): void {
            Storage::disk('r2')->deleteDirectory('workspaces/'.$asset->user_id.'/presentations/'.$asset->id);
        });
        MediaAsset::where('kind', 'presentation')->where('source', 'native')->where('status', 'deleting')->each(function (MediaAsset $asset): void {
            if (Storage::disk('r2')->deleteDirectory('workspaces/'.$asset->user_id.'/presentations/'.$asset->id)) {
                File::deleteDirectory(storage_path('app/private/word-slides/'.$asset->id));
                $asset->delete();
            }
        });
        $directory = storage_path('app/private/word-slides');
        if (is_dir($directory)) {
            foreach (File::directories($directory) as $path) {
                if (File::lastModified($path) < $cutoff->timestamp && preg_match('/^[a-f0-9-]{36}$/', basename($path))) {
                    File::deleteDirectory($path);
                }
            }
        }

        return self::SUCCESS;
    }
}
