<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_automation_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('trigger', 40)->unique();
            $table->string('name', 150);
            $table->json('template');
            $table->boolean('enabled')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('last_dispatched_at')->nullable();
            $table->timestamps();
        });
        Schema::table('email_campaigns', function (Blueprint $table): void {
            $table->foreignId('automation_rule_id')->nullable()->constrained('marketing_automation_rules')->restrictOnDelete();
            $table->unsignedInteger('automation_rule_version')->nullable();
        });
        Schema::create('marketing_automation_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rule_id')->constrained('marketing_automation_rules')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('campaign_id')->constrained('email_campaigns')->restrictOnDelete();
            $table->string('trigger_key', 64);
            $table->timestamp('created_at');
            $table->unique(['rule_id', 'user_id', 'trigger_key'], 'automation_delivery_once');
        });
        Schema::table('customer_journey_events', function (Blueprint $table): void {
            $table->index(['user_id', 'event', 'occurred_at'], 'journey_user_event_time');
            $table->index(['visitor_id', 'event', 'occurred_at'], 'journey_visitor_event_time');
        });
    }

    public function down(): void
    {
        Schema::table('customer_journey_events', function (Blueprint $table): void {
            $table->dropIndex('journey_user_event_time');
            $table->dropIndex('journey_visitor_event_time');
        });
        Schema::dropIfExists('marketing_automation_deliveries');
        Schema::table('email_campaigns', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('automation_rule_id');
            $table->dropColumn('automation_rule_version');
        });
        Schema::dropIfExists('marketing_automation_rules');
    }
};
