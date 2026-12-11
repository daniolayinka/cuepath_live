<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->json('customer_tags')->nullable());
        Schema::create('campaign_segments', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->json('rules');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::create('email_campaigns', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('mode', 24);
            $table->foreignId('source_entry_id')->nullable()->constrained('content_entries')->restrictOnDelete();
            $table->json('draft');
            $table->json('snapshot')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('pause_reason', 300)->nullable();
            $table->timestamps();
        });
        Schema::create('campaign_recipients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->constrained('email_campaigns')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('email');
            $table->string('status', 24)->default('reviewed')->index();
            $table->string('token_hash', 64)->unique();
            $table->text('token_ciphertext');
            $table->string('message_id')->nullable()->index();
            $table->string('reason', 300)->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('first_opened_at')->nullable();
            $table->timestamp('last_opened_at')->nullable();
            $table->unsignedInteger('open_count')->default(0);
            $table->timestamp('first_clicked_at')->nullable();
            $table->timestamp('last_clicked_at')->nullable();
            $table->unsignedInteger('click_count')->default(0);
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->uuid('conversion_payment_id')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'user_id']);
            $table->unique(['campaign_id', 'email']);
        });
        Schema::create('campaign_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->constrained('email_campaigns')->cascadeOnDelete();
            $table->text('url');
            $table->string('url_hash', 64);
            $table->unique(['campaign_id', 'url_hash']);
        });
        Schema::create('campaign_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipient_id')->constrained('campaign_recipients')->cascadeOnDelete();
            $table->string('event', 30)->index();
            $table->string('dedupe_key', 64)->nullable()->unique();
            $table->foreignId('link_id')->nullable()->constrained('campaign_links')->cascadeOnDelete();
            $table->timestamp('occurred_at')->index();
        });
        Schema::create('email_suppressions', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->unique();
            $table->string('reason', 30);
            $table->timestamp('created_at');
        });
        Schema::table('billing_payments', fn (Blueprint $table) => $table->unsignedBigInteger('campaign_recipient_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('billing_payments', fn (Blueprint $table) => $table->dropColumn('campaign_recipient_id'));
        Schema::dropIfExists('email_suppressions');
        Schema::dropIfExists('campaign_events');
        Schema::dropIfExists('campaign_links');
        Schema::dropIfExists('campaign_recipients');
        Schema::dropIfExists('email_campaigns');
        Schema::dropIfExists('campaign_segments');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('customer_tags'));
    }
};
