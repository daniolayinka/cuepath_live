<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companion_pairings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('target_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('claimed_by')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('code_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('connected_until')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
        Schema::table('studio_states', function (Blueprint $table): void {
            $table->json('companion_cursor')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('studio_states', fn (Blueprint $table) => $table->dropColumn('companion_cursor'));
        Schema::dropIfExists('companion_pairings');
    }
};
