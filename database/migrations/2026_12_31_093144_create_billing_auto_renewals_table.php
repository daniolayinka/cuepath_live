<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('billing_auto_renewals', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('enrollment_reference', 80)->unique();
            $table->string('environment', 12);
            $table->string('status', 32);
            $table->text('token')->nullable();
            $table->timestamp('next_charge_at')->nullable();
            $table->index(['status', 'next_charge_at']);
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3);
            $table->string('interval', 12);
            $table->string('plan_slug', 40);
            $table->json('plan_snapshot');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('billing_auto_renewals');
    }
};
