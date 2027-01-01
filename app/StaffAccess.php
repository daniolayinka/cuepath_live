<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class StaffAccess
{
    public const ROLES = ['administrator', 'support', 'editorial_executive', 'editorial_manager', 'marketing_executive', 'marketing_manager'];

    public const PERMISSIONS = [
        'admin.access' => self::ROLES,
        'admin.overview' => ['administrator', 'support'],
        'admin.staff' => ['administrator'],
        'admin.accounts' => ['administrator', 'support'],
        'admin.payments' => ['administrator'],
        'admin.audit' => ['administrator'],
        'admin.content' => ['administrator', 'editorial_executive', 'editorial_manager'],
        'admin.content_media' => ['administrator', 'editorial_manager', 'editorial_executive', 'marketing_manager', 'marketing_executive'],
        'admin.publish' => ['administrator', 'editorial_manager'],
        'admin.manage_accounts' => ['administrator'],
        'admin.support' => ['administrator', 'support'],
        'admin.plans' => ['administrator'],
        'admin.marketing' => ['administrator', 'marketing_executive', 'marketing_manager'],
        'admin.operations' => ['administrator', 'support'],
        'admin.campaigns' => ['administrator', 'marketing_executive', 'marketing_manager'],
        'admin.send_campaigns' => ['administrator', 'marketing_manager'],
    ];

    public static function isSuperPrincipal(User $user): bool
    {
        return DB::table('super_admin_principal')->where('id', 1)->where('user_id', $user->getKey())->exists();
    }

    public static function isSuper(User $user): bool
    {
        return self::isSuperPrincipal($user) && $user->is_active && $user->hasVerifiedEmail()
            && $user->staff_role === 'administrator' && strtolower($user->email) === 'teaminventivo22@gmail.com';
    }

    public static function maskedEmail(string $email): string
    {
        return mb_substr($email, 0, 1).'•••@•••';
    }

    public static function redactEmails(?string $text): ?string
    {
        return $text === null ? null : preg_replace_callback('/[\w.%+\-]+@[\w.\-]+\.[\pL]{2,}/u', fn (array $match): string => self::maskedEmail($match[0]), $text);
    }

    public static function allows(User $user, string $permission): bool
    {
        return $user->is_active && $user->hasVerifiedEmail()
            && in_array($user->staff_role, self::PERMISSIONS[$permission] ?? [], true);
    }
}
