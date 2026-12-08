<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('paid_until')->nullable();
            $table->string('billing_interval', 10)->nullable();
        });
        Schema::create('billing_payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('reference', 80)->unique();
            $table->string('interval', 10);
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3);
            $table->string('email');
            $table->string('environment', 10);
            $table->string('status', 20)->default('pending');
            $table->text('checkout_url')->nullable();
            $table->string('gateway_reference')->nullable()->unique();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('access_until')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_payments');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['paid_until', 'billing_interval']));
    }
};
