<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('super_admin_principal', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
        });
        $principal = DB::table('users')->where('email', 'teaminventivo22@gmail.com')->where('staff_role', 'administrator')
            ->where('is_active', true)->whereNotNull('email_verified_at')->whereNull('account_owner_id')->value('id');
        if ($principal !== null) {
            DB::table('super_admin_principal')->insert(['id' => 1, 'user_id' => $principal]);
        }
        Schema::table('email_campaigns', function (Blueprint $table): void {
            $table->unsignedBigInteger('last_edited_by')->nullable();
        });
        DB::table('admin_audit_events')->where('action', 'campaign.save')->whereNotNull('actor_id')->chunkById(250, function ($events): void {
            foreach ($events as $event) {
                $id = json_decode($event->details, true)['campaign_id'] ?? null;
                if ($id !== null) {
                    DB::table('email_campaigns')->where('id', $id)->update(['last_edited_by' => $event->actor_id]);
                }
            }
        });
        Schema::table('subscription_followups', function (Blueprint $table): void {
            $table->unsignedBigInteger('queued_by')->nullable();
        });
        foreach (['editor' => 'editorial_executive', 'publisher' => 'editorial_manager'] as $old => $new) {
            DB::table('users')->where('staff_role', $old)->update(['staff_role' => $new, 'staff_access_version' => DB::raw('staff_access_version + 1')]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('super_admin_principal');
        foreach (['editorial_executive' => 'editor', 'editorial_manager' => 'publisher'] as $old => $new) {
            DB::table('users')->where('staff_role', $old)->update(['staff_role' => $new]);
        }
        Schema::table('subscription_followups', fn (Blueprint $table) => $table->dropColumn('queued_by'));
        Schema::table('email_campaigns', fn (Blueprint $table) => $table->dropColumn('last_edited_by'));
    }
};
