<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_plans', function (Blueprint $table): void {
            $table->string('slug', 40)->primary();
            $table->string('name', 80);
            $table->unsignedBigInteger('monthly_amount');
            $table->unsignedBigInteger('annual_amount');
            $table->unsignedBigInteger('storage_bytes');
            $table->unsignedInteger('additional_members');
            $table->json('features');
            $table->boolean('active')->default(true);
            $table->boolean('public')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->string('billing_plan_slug', 40)->nullable();
            $table->string('complimentary_plan_slug', 40)->nullable();
            $table->timestamp('complimentary_until')->nullable();
            $table->unsignedInteger('session_version')->default(0);
            $table->unsignedInteger('management_version')->default(0);
            $table->boolean('marketing_opt_in')->default(false);
            $table->timestamp('marketing_opt_in_at')->nullable();
        });
        Schema::table('billing_payments', function (Blueprint $table): void {
            $table->string('plan_slug', 40)->nullable();
            $table->json('plan_snapshot')->nullable();
        });
        Schema::create('customer_journey_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->uuid('visitor_id')->nullable()->index();
            $table->string('event', 48)->index();
            $table->json('context');
            $table->timestamp('occurred_at')->index();
        });
        Schema::create('subscription_followups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('subject', 150);
            $table->text('body');
            $table->string('status', 20)->default('draft')->index();
            $table->string('stage', 40);
            $table->string('reason', 500);
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_followups');
        Schema::dropIfExists('customer_journey_events');
        Schema::table('billing_payments', fn (Blueprint $table) => $table->dropColumn(['plan_slug', 'plan_snapshot']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['billing_plan_slug', 'complimentary_plan_slug', 'complimentary_until', 'session_version', 'management_version', 'marketing_opt_in', 'marketing_opt_in_at']));
        Schema::dropIfExists('billing_plans');
    }
};
