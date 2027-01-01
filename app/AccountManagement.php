<?php

namespace App;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountManagement
{
    /** @param array<string, mixed> $data */
    public function change(User $actor, int $targetId, array $data): void
    {
        Cache::lock('platform-account-management', 15)->block(5, function () use ($actor, $targetId, $data): void {
            DB::transaction(function () use ($actor, $targetId, $data): void {
                $expectedVersion = $actor->staff_access_version;
                $actor = User::lockForUpdate()->findOrFail($actor->id);
                abort_unless($actor->staff_access_version === $expectedVersion, 403);
                $target = User::lockForUpdate()->findOrFail($targetId);
                $this->validateCondition((int) $target->management_version === (int) $data['version'], 'version', 'This account changed. Reload before applying an action.');
                $action = $data['action'];
                abort_if(StaffAccess::isSuperPrincipal($target) && ! StaffAccess::isSuper($actor), 403);
                abort_if(in_array($action, ['grant_access', 'revoke_access'], true) && ! StaffAccess::isSuper($actor), 403);
                abort_if($action === 'role' && ! in_array($data['role'], [...StaffAccess::ROLES, 'customer'], true), 403);
                $supportAction = $action === 'revoke_sessions';
                abort_unless(StaffAccess::allows($actor, $supportAction ? 'admin.support' : 'admin.manage_accounts'), 403);
                $this->validateCondition($actor->id !== $target->id || ! in_array($action, ['suspend', 'role', 'revoke_sessions'], true), 'action', 'Use another administrator to change your own platform access.');
                abort_if($supportAction && $actor->staff_role === 'support' && $target->staff_role, 403);
                $before = $target->only(['is_active', 'staff_role', 'complimentary_until', 'complimentary_plan_slug', 'session_version', 'management_version', 'customer_tags']);
                if (in_array($action, ['suspend', 'role'], true) && $target->staff_role === 'administrator'
                    && ($action === 'suspend' || ($data['role'] ?? null) !== 'administrator')) {
                    $this->validateCondition(User::where('staff_role', 'administrator')->where('is_active', true)->count() > 1, 'action', 'The last active administrator cannot be removed.');
                }
                if ($action === 'role') {
                    $this->validateCondition($target->is_active && $target->hasVerifiedEmail(), 'role', 'Staff access requires an active, email-verified account.');
                    $target->staff_role = $data['role'] === 'customer' ? null : $data['role'];
                    $target->staff_access_version++;
                } elseif ($action === 'suspend' || $action === 'reactivate') {
                    $target->is_active = $action === 'reactivate';
                } elseif ($action === 'tags') {
                    $target->customer_tags = array_values(array_unique($data['tags'] ?? []));
                } elseif ($action === 'grant_access') {
                    $this->validateCondition($target->isOwner() && $target->is_active, 'action', 'Grant access to an active workspace owner.');
                    $plan = app(PlanCatalog::class)->find($data['plan_slug']);
                    abort_unless($plan['active'], 422, 'Choose an active plan.');
                    $until = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['expires_at'], PublicContent::TIMEZONE)->startOfMinute()->utc();
                    if (! $until->isFuture() || $until->greaterThan(now()->addYears(10))) {
                        throw ValidationException::withMessages(['expires_at' => 'Choose a future expiry within 10 years, in '.PublicContent::TIMEZONE.'.']);
                    }
                    $target->complimentary_plan_slug = $plan['slug'];
                    $target->complimentary_until = $until;
                } elseif ($action === 'revoke_access') {
                    $target->complimentary_until = null;
                    $target->complimentary_plan_slug = null;
                }
                if (in_array($action, ['suspend', 'role', 'revoke_sessions'], true)) {
                    $ids = $action === 'suspend' && $target->isOwner() ? User::where('id', $target->id)->orWhere('account_owner_id', $target->id)->pluck('id')->all() : [$target->id];
                    User::whereIn('id', $ids)->where('id', '!=', $target->id)->increment('session_version');
                    $target->session_version++;
                    DB::table('sessions')->whereIn('user_id', $ids)->delete();
                    DB::table('companion_pairings')->whereIn('target_user_id', $ids)->orWhereIn('claimed_by', $ids)->update(['revoked_at' => now()]);
                }
                $target->management_version++;
                $target->save();
                AdminAudit::record($actor->id, 'account.'.$action, $target->id, details: ['reason' => $data['reason'],
                    'before' => $before, 'after' => $target->only(array_keys($before))]);
            });
        });
    }

    private function validateCondition(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
