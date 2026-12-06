<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('studio_states', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->autoIncrement()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('studio_states')->max('id') > 255) {
            throw new RuntimeException('Existing member outputs exceed the legacy ID limit.');
        }
        Schema::table('studio_states', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->autoIncrement(false)->change();
        });
    }
};
