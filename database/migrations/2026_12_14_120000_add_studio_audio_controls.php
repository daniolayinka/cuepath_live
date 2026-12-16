<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('studio_states', function (Blueprint $table): void {
            $table->json('audio')->nullable();
        });
        Schema::create('studio_audio_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('studio_state_id')->unique()->constrained('studio_states')->cascadeOnDelete();
            $table->uuid('client_id')->nullable();
            $table->uuid('generation');
            $table->timestamp('expires_at')->nullable();
            $table->boolean('active')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_audio_sessions');
        Schema::table('studio_states', fn (Blueprint $table) => $table->dropColumn('audio'));
    }
};
