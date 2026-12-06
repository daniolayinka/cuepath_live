<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transcript_groups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->timestamps();
        });
        Schema::create('transcript_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('transcript_group_id')->constrained()->cascadeOnDelete();
            $table->uuid('session_id');
            $table->unsignedInteger('sequence');
            $table->text('body');
            $table->string('language', 20);
            $table->timestamp('captured_at');
            $table->timestamps();
            $table->index(['transcript_group_id', 'captured_at', 'sequence'], 'transcript_entries_group_capture_sequence');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transcript_entries');
        Schema::dropIfExists('transcript_groups');
    }
};
