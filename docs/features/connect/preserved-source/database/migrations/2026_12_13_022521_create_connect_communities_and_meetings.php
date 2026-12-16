<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connect_communities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('slug', 120)->unique();
            $table->string('description', 1000)->nullable();
            $table->timestamps();
        });
        Schema::create('connect_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('community_id')->constrained('connect_communities')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['community_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });
        Schema::create('connect_meetings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('community_id')->constrained('connect_communities')->cascadeOnDelete();
            $table->foreignId('studio_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('title', 160);
            $table->string('status', 20)->default('scheduled')->index();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->uuid('generation');
            $table->unsignedBigInteger('revision')->default(0);
            $table->unsignedInteger('capacity');
            $table->timestamp('media_heartbeat_at')->nullable();
            $table->string('media_status', 24)->default('unavailable');
            $table->timestamps();
            $table->index(['community_id', 'status']);
        });
        Schema::create('connect_participations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('meeting_id')->constrained('connect_meetings')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->uuid('connection_id');
            $table->uuid('media_generation')->nullable();
            $table->string('status', 24)->default('watching');
            $table->boolean('camera_requested')->default(false);
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('consented_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->timestamps();
            $table->unique(['meeting_id', 'user_id']);
            $table->index(['meeting_id', 'last_seen_at']);
        });
        Schema::create('connect_production_commands', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('meeting_id')->constrained('connect_meetings')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('participation_id')->nullable()->constrained('connect_participations')->restrictOnDelete();
            $table->uuid('generation');
            $table->unsignedBigInteger('revision');
            $table->string('action', 20);
            $table->string('status', 20)->default('pending');
            $table->json('payload');
            $table->string('failure', 255)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'expires_at']);
        });
        Schema::create('connect_media_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('meeting_id')->constrained('connect_meetings')->cascadeOnDelete();
            $table->timestamp('created_at');
        });
        Schema::table('studio_states', fn (Blueprint $table) => $table->json('community_feed')->nullable());
    }

    public function down(): void
    {
        Schema::table('studio_states', fn (Blueprint $table) => $table->dropColumn('community_feed'));
        foreach (['connect_media_events', 'connect_production_commands', 'connect_participations', 'connect_meetings', 'connect_memberships', 'connect_communities'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
