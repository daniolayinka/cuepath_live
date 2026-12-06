<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('graphic_items', function (Blueprint $table): void {
            $table->json('import_source')->nullable();
        });
        Schema::create('song_import_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('batch_id');
            $table->string('payload_hash', 64);
            $table->json('result');
            $table->timestamps();
            $table->unique(['user_id', 'batch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('song_import_receipts');
        Schema::table('graphic_items', fn (Blueprint $table) => $table->dropColumn('import_source'));
    }
};
