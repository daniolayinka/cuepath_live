<?php

use Database\Seeders\PublicContentSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new PublicContentSeeder)->registerDestinations();
    }

    public function down(): void
    {
        // Keep edited CMS pages and revision history on rollback.
    }
};
