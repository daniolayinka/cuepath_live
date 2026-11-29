<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('studio_states', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('output_token', 64)->unique();
            $table->json('snapshot')->nullable();
            $table->unsignedBigInteger('revision')->default(0);
            $table->json('branding');
            $table->unsignedSmallInteger('fade_ms')->default(300);
            $table->boolean('reduced_motion')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_states');
    }
};
