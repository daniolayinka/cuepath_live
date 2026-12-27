<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('studio_states', function (Blueprint $table) {
            $table->text('programme_stream')->nullable();
            $table->boolean('programme_stream_active')->default(false)->index();
        });
    }

    public function down(): void
    {
        Schema::table('studio_states', fn (Blueprint $table) => $table->dropColumn(['programme_stream', 'programme_stream_active']));
    }
};
