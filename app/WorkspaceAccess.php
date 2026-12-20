<?php

namespace App;

use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class WorkspaceAccess
{
    public function owner(User $user): ?User
    {
        return $user->isOwner() ? $user : User::find($user->workspaceId());
    }

    public function paid(User $user): bool
    {
        $owner = $this->owner($user);
        if (! $user->is_active || ! $owner?->is_active) {
            return false;
        }
        if (! config('billing.enforce')) {
            return true;
        }

        return (bool) ($owner->paid_until?->isFuture() || $owner->complimentary_until?->isFuture());
    }

    /** @return array<string, mixed> */
    public function plan(User $user): array
    {
        $owner = $this->owner($user);

        return app(PlanCatalog::class)->find($owner?->complimentary_until?->isFuture() ? ($owner->complimentary_plan_slug ?: 'paid') : ($owner?->billing_plan_slug ?: 'paid'));
    }

    public function allows(User $user, string $feature): bool
    {
        if ($feature === 'bible') {
            return config('billing.bible_enabled') && $user->is_active
                && ($user->isOwner() || $this->allows($user, 'team'));
        }

        return $this->paid($user) && (! config('billing.enforce') || in_array($feature, $this->plan($user)['features'], true));
    }

    public function requireFeature(User $user, string $feature): void
    {
        abort_unless($this->allows($user, $feature), 403, $feature === 'bible' && ! config('billing.bible_enabled') ? 'Bible access is not available yet.' : 'This feature requires an active paid plan.');
    }

    public function storageLimit(?User $user = null): int
    {
        $plan = $user ? $this->plan($user) : app(PlanCatalog::class)->find();

        $cap = $plan['slug'] === 'paid' && $plan['version'] === 0 ? config('media.library_limit_bytes') : config('media.hard_library_limit_bytes');

        return min((int) $cap, $plan['storage_bytes']);
    }

    public function usedStorage(User $user): int
    {
        return (int) MediaAsset::where('user_id', $user->workspaceId())->whereIn('source', ['r2', 'native'])->sum('size');
    }

    public function requireSeat(User $owner, ?int $exceptMember = null, ?string $exceptInvitation = null): void
    {
        if (! config('billing.enforce')) {
            return;
        }
        $this->requireFeature($owner, 'team');
        $members = User::where('account_owner_id', $owner->id)->where('is_active', true)->when($exceptMember, fn ($query) => $query->whereKeyNot($exceptMember))->count();
        $pending = DB::table('team_invitations')->where('owner_id', $owner->id)->whereNull('accepted_at')->where('expires_at', '>', now())->when($exceptInvitation, fn ($query) => $query->where('id', '!=', $exceptInvitation))->count();
        abort_if($members + $pending >= $this->plan($owner)['additional_members'], 422, 'Your plan team limit has been reached. Remove a member or cancel an invitation to free a seat.');
    }

    public function summary(User $user): array
    {
        $owner = $this->owner($user);
        $paid = $this->paid($user);
        $plan = $this->plan($user);
        $until = $owner?->complimentary_until?->isFuture() ? $owner->complimentary_until : $owner?->paid_until;
        if ($owner?->paid_until?->isFuture() && $owner?->complimentary_until?->isFuture() && ($owner->billing_plan_slug ?: 'paid') === ($owner->complimentary_plan_slug ?: 'paid') && $owner->paid_until->greaterThan($until)) {
            $until = $owner->paid_until;
        }

        return [
            'plan' => $paid ? 'paid' : 'free',
            'paid_until' => $until?->toIso8601String(),
            'payment_paid_until' => $owner?->paid_until?->toIso8601String(),
            'complimentary_until' => $owner?->complimentary_until?->toIso8601String(),
            'plan_slug' => $plan['slug'], 'plan_name' => $plan['name'],
            'interval' => $owner?->billing_interval,
            'is_owner' => $user->isOwner(),
            'currency' => config('billing.currency'),
            'prices' => app(PlanCatalog::class)->prices($plan['slug']),
            'storage_limit_bytes' => $paid ? $this->storageLimit($user) : 0,
            'storage_used_bytes' => $this->usedStorage($user),
            'additional_members' => $paid ? $plan['additional_members'] : 0,
            'features' => collect(['song', 'lower_third', 'excerpt', 'ticker', 'video', 'file', 'transcribe', 'bible', 'team', 'companion'])->mapWithKeys(fn ($feature) => [$feature => $this->allows($user, $feature)])->all(),
        ];
    }

    public function filterOutput(?User $user, array $payload): array
    {
        if (isset($payload['logo_overlay']) && (! $user || ! $this->allows($user, 'branding'))) {
            $payload['logo_overlay'] = null;
        }
        if ($user && (! $user->is_active || ! $this->owner($user)?->is_active)) {
            $payload['entitlement'] = 'disabled';
            foreach (['snapshot', 'logo_overlay', 'ticker', 'background', 'prepared_media', 'audio'] as $key) {
                $payload[$key] = null;
            }

            return $payload;
        }
        if (! config('billing.enforce')) {
            return $payload;
        }
        $payload['entitlement'] = ($user && $this->paid($user) ? 'paid' : 'free').(config('billing.bible_enabled') ? '-bible' : '-no-bible');
        if (! $user || ! $user->is_active || (! $user->isOwner() && ! $this->paid($user))) {
            $payload['entitlement'] = 'disabled';
            $payload['snapshot'] = null;
            $payload['ticker'] = null;
            $payload['background'] = null;
            $payload['prepared_media'] = null;
            $payload['audio'] = null;

            return $payload;
        }
        if (isset($payload['snapshot']['kind']) && ! $this->allows($user, $payload['snapshot']['kind'])) {
            $payload['snapshot'] = null;
        }
        if (! $this->paid($user)) {
            $payload['ticker'] = null;
            $payload['background'] = null;
            $payload['prepared_media'] = null;
            $payload['audio'] = null;
        }

        return $payload;
    }
}
