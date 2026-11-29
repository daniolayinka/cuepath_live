<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('graphic_items', function (Blueprint $table) {
            $table->text('lyrics')->nullable();
            $table->string('artist', 150)->nullable();
        });
        DB::table('graphic_items')->where('kind', 'song')->orderBy('id')->chunkById(100, function ($items): void {
            foreach ($items as $item) {
                $sections = json_decode($item->sections ?? '[]', true);
                $lyrics = implode("\n\n", array_filter(array_map(fn (array $section): string => trim($section['text'] ?? ''), $sections), fn (string $text): bool => $text !== ''));
                DB::table('graphic_items')->where('id', $item->id)->update(['lyrics' => $lyrics]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('graphic_items', function (Blueprint $table) {
            $table->dropColumn(['lyrics', 'artist']);
        });
    }
};
