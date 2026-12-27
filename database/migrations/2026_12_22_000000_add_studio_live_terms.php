<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_plans', function (Blueprint $table): void {
            $table->json('live_terms')->nullable();
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('studio_live_until')->nullable();
            $table->unsignedInteger('studio_live_revision')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['studio_live_until', 'studio_live_revision']));
        Schema::table('billing_plans', fn (Blueprint $table) => $table->dropColumn('live_terms'));
    }
};
