<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('kind', 20);
            $table->string('source', 20);
            $table->string('status', 20)->default('ready');
            $table->text('url')->nullable();
            $table->string('path')->nullable();
            $table->string('content_type', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
        Schema::table('studio_states', function (Blueprint $table): void {
            $table->json('background')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('studio_states', fn (Blueprint $table) => $table->dropColumn('background'));
        Schema::dropIfExists('media_assets');
    }
};
