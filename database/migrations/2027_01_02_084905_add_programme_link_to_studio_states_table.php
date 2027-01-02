<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('studio_states', function (Blueprint $table) {
            $table->string('programme_alias', 100)->nullable()->unique();
            $table->string('alias_generation', 64)->nullable();
            $table->timestamp('outputs_until')->nullable();
            $table->boolean('outputs_closed')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('studio_states', function (Blueprint $table) {
            $table->dropUnique(['programme_alias']);
            $table->dropColumn(['programme_alias', 'alias_generation', 'outputs_until', 'outputs_closed']);
        });
    }
};
