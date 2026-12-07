<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (DB::table('media_groups')->where('kind', 'video')->orderBy('created_at')->get() as $group) {
                $assets = DB::table('media_assets')->where('group_id', $group->id)->orderBy('created_at')->orderBy('id')->get();
                $slideImages = [];
                foreach ($assets->where('kind', 'slideshow') as $asset) {
                    $slideImages = array_merge($slideImages, json_decode($asset->metadata ?? '{}', true)['image_ids'] ?? []);
                }
                $buckets = [];
                foreach ($assets as $asset) {
                    $kind = $asset->kind === 'image' && in_array($asset->id, $slideImages, true) ? 'slideshow' : $asset->kind;
                    $buckets[$kind][] = $asset->id;
                }
                if (! $buckets) {
                    continue;
                }
                uasort($buckets, fn (array $left, array $right): int => count($right) <=> count($left));
                $primary = array_key_first($buckets);
                DB::table('media_groups')->where('id', $group->id)->update(['kind' => $primary]);
                foreach ($buckets as $kind => $ids) {
                    if ($kind === $primary) {
                        continue;
                    }
                    $id = (string) Str::uuid();
                    $suffix = ['video' => 'Videos', 'image' => 'Images', 'slideshow' => 'Slideshows'][$kind];
                    DB::table('media_groups')->insert(['id' => $id, 'user_id' => $group->user_id, 'name' => mb_substr($group->name, 0, 140).' · '.$suffix, 'kind' => $kind, 'created_at' => $group->created_at, 'updated_at' => now()]);
                    DB::table('media_assets')->whereIn('id', $ids)->update(['group_id' => $id]);
                }
            }
        });
    }

    public function down(): void
    {
        DB::table('media_groups')->whereIn('kind', ['image', 'slideshow'])->update(['kind' => 'video']);
    }
};
