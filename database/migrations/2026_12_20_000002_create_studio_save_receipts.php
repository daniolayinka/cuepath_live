<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('studio_save_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('workspace_id');
            $table->uuid('request_id');
            $table->string('digest', 64);
            $table->string('item_id', 64);
            $table->unique(['user_id', 'workspace_id', 'request_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_save_receipts');
    }
};
