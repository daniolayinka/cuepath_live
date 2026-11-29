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
            $table->json('people')->nullable();
        });
        DB::table('graphic_items')->where('kind', 'lower_third')->orderBy('id')->chunkById(100, function ($items): void {
            foreach ($items as $item) {
                $config = json_decode($item->config, true);
                $people = trim($config['name'] ?? '') === '' ? [] : [['name' => $config['name'], 'subtitle' => $config['subtitle'] ?? '']];
                DB::table('graphic_items')->where('id', $item->id)->update(['people' => json_encode($people)]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('graphic_items', function (Blueprint $table) {
            $table->dropColumn('people');
        });
    }
};
