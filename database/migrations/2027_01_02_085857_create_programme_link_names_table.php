<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programme_link_names', function (Blueprint $table) {
            $table->string('alias', 100)->primary();
        });
        DB::table('programme_link_names')->insertUsing(['alias'], DB::table('studio_states')->select('programme_alias')->whereNotNull('programme_alias'));
    }

    public function down(): void
    {
        Schema::dropIfExists('programme_link_names');
    }
};
