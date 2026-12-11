<?php

namespace App;

use App\Models\User;

class StaffAccess
{
    public const ROLES = ['administrator', 'support', 'editor', 'publisher'];

    public const PERMISSIONS = [
        'admin.access' => self::ROLES,
        'admin.overview' => ['administrator', 'support'],
        'admin.accounts' => ['administrator', 'support'],
        'admin.payments' => ['administrator'],
        'admin.audit' => ['administrator'],
        'admin.content' => ['administrator', 'editor', 'publisher'],
        'admin.publish' => ['administrator', 'publisher'],
        'admin.manage_accounts' => ['administrator'],
        'admin.support' => ['administrator', 'support'],
        'admin.plans' => ['administrator'],
        'admin.marketing' => ['administrator'],
        'admin.operations' => ['administrator', 'support'],
        'admin.campaigns' => ['administrator', 'editor', 'publisher'],
        'admin.send_campaigns' => ['administrator'],
    ];

    public static function allows(User $user, string $permission): bool
    {
        return $user->is_active && $user->hasVerifiedEmail()
            && in_array($user->staff_role, self::PERMISSIONS[$permission] ?? [], true);
    }
}
