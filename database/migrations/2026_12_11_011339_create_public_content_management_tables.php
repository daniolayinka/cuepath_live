<?php

use Database\Seeders\PublicContentSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 12)->index();
            $table->string('slug', 160);
            $table->string('published_slug', 160)->nullable();
            $table->json('draft');
            $table->json('published')->nullable();
            $table->string('status', 16)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['kind', 'slug']);
            $table->unique(['kind', 'published_slug']);
        });
        Schema::create('content_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entry_id')->constrained('content_entries')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 24);
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->timestamp('created_at');
        });
        Schema::create('content_redirects', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 160)->unique();
            $table->foreignId('entry_id')->constrained('content_entries')->restrictOnDelete();
            $table->timestamp('created_at');
        });
        Schema::create('editorial_assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('path');
            $table->string('content_type', 40);
            $table->unsignedBigInteger('size');
            $table->timestamp('created_at');
        });
        (new PublicContentSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('editorial_assets');
        Schema::dropIfExists('content_redirects');
        Schema::dropIfExists('content_revisions');
        Schema::dropIfExists('content_entries');
    }
};
