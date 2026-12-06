<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('account_owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
        });
        Schema::table('studio_states', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
        });
        foreach (['graphic_items', 'logo_assets'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            });
        }
        $owner = DB::table('users')->orderBy('id')->value('id');
        if ($owner) {
            DB::table('studio_states')->where('id', 1)->update(['user_id' => $owner]);
            DB::table('graphic_items')->update(['user_id' => $owner]);
            DB::table('logo_assets')->update(['user_id' => $owner]);
        }
        Schema::create('team_invitations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('email');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });
        Schema::create('transcript_captures', function (Blueprint $table): void {
            $table->foreignUuid('group_id')->primary()->constrained('transcript_groups')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_id');
            $table->timestamp('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transcript_captures');
        Schema::dropIfExists('team_invitations');
        foreach (['graphic_items', 'logo_assets', 'studio_states'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('user_id'));
        }
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('account_owner_id');
            $table->dropColumn('is_active');
        });
    }
};
