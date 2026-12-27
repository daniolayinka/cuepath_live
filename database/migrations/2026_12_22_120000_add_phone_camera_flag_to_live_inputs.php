<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('live_inputs', function (Blueprint $table): void {
            $table->boolean('is_phone_camera')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('live_inputs', function (Blueprint $table): void {
            $table->dropColumn('is_phone_camera');
        });
    }
};
