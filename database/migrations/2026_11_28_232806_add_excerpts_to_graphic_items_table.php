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
            $table->json('excerpts')->nullable();
        });
        DB::table('graphic_items')->where('kind', 'excerpt')->orderBy('id')->chunkById(100, function ($items): void {
            foreach ($items as $item) {
                $config = json_decode($item->config, true);
                $excerpts = trim($config['body'] ?? '') === '' ? [] : [['body' => $config['body'], 'reference' => $config['reference'] ?? '']];
                DB::table('graphic_items')->where('id', $item->id)->update(['excerpts' => json_encode($excerpts)]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('graphic_items', function (Blueprint $table) {
            $table->dropColumn('excerpts');
        });
    }
};
