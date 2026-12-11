<?php

namespace App;

use Illuminate\Support\Facades\DB;

class AdminAudit
{
    /** @param array<string, mixed> $details */
    public static function record(?int $actorId, string $action, ?int $targetId = null, string $result = 'success', array $details = []): void
    {
        DB::table('admin_audit_events')->insert([
            'actor_id' => $actorId,
            'target_user_id' => $targetId,
            'action' => $action,
            'result' => $result,
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
