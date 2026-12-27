<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('studio_programme_buffers', function (Blueprint $table) {
            $table->foreignId('studio_state_id')->primary()->constrained('studio_states')->cascadeOnDelete();
            $table->uuid('generation');
            $table->string('token_hash', 64);
            $table->uuid('run_id')->nullable();
            $table->timestamp('heartbeat_at')->nullable()->index();
            $table->timestamp('requested_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_programme_buffers');
    }
};
