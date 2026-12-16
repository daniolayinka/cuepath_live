<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_inputs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('group_id')->nullable()->constrained('media_groups')->nullOnDelete();
            $table->string('name', 160);
            $table->string('type', 20);
            $table->text('receiver_url')->nullable();
            $table->timestamps();
        });
        Schema::create('studio_input_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('studio_state_id')->unique()->constrained('studio_states')->cascadeOnDelete();
            $table->uuid('client_id')->nullable();
            $table->uuid('generation');
            $table->timestamp('lease_expires_at')->nullable();
            $table->json('prepared_inputs')->nullable();
            $table->foreignUuid('live_input_id')->nullable()->constrained('live_inputs')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_input_sessions');
        Schema::dropIfExists('live_inputs');
    }
};
