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

        return (bool) ($owner->paid_until?->isFuture() || $owner->complimentary_until?->isFuture() || $owner->trial_ends_at?->isFuture());
    }

    /** @return array<string, mixed> */
    public function plan(User $user): array
    {
        $owner = $this->owner($user);

        $catalog = app(PlanCatalog::class);
        $slug = $owner?->complimentary_until?->isFuture() ? ($owner->complimentary_plan_slug ?: 'paid') : ($owner?->billing_plan_slug ?: 'paid');
        if (! $owner?->trial_ends_at?->isFuture()) {
            $plan = $catalog->find($slug);
            if ($owner?->complimentary_until?->isFuture()) {
                $plan['features'] = PlanCatalog::FEATURES;
            }

            return $plan;
        }

        $studio = $catalog->find();
        $plan = $slug !== 'paid' && ($owner->paid_until?->isFuture() || $owner->complimentary_until?->isFuture()) ? $catalog->find($slug) : $studio;
        $plan['features'] = array_values(array_unique([...$plan['features'], ...PlanCatalog::FEATURES]));
        $plan['storage_bytes'] = max($plan['storage_bytes'], $studio['storage_bytes']);
        $plan['additional_members'] = max($plan['additional_members'], $studio['additional_members']);

        return $plan;
    }

    public function allows(User $user, string $feature): bool
    {
        if ($feature === 'live_inputs') {
            $owner = $this->owner($user);

            if ($owner?->complimentary_until?->isFuture()) {
                return $user->is_active && $owner->is_active;
            }

            return $user->is_active && $owner?->is_active && $owner->studio_live_until?->isFuture()
                && ($owner->trial_ends_at?->isFuture() || $owner->paid_until?->isFuture() || $owner->complimentary_until?->isFuture())
                && in_array('video', $this->plan($user)['features'], true);
        }
        if ($feature === 'bible') {
            return config('billing.bible_enabled') && $user->is_active
                && ($user->isOwner() || $this->allows($user, 'team'));
        }

        return $this->paid($user) && (! config('billing.enforce') || in_array($feature, $this->plan($user)['features'], true));
    }

    public function landingRoute(User $user): string
    {
        $layout = request()->cookie('cuepath_layout');
        $mobile = $layout === 'mobile' || ($layout === null && request()->header('Sec-CH-UA-Mobile') === '?1');

        return $mobile && $this->allows($user, 'companion') ? 'companion' : 'studio';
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
        $complimentary = (bool) ($user->is_active && $owner?->is_active && $owner->complimentary_until?->isFuture());
        $until = $owner?->complimentary_until?->isFuture() ? $owner->complimentary_until : $owner?->paid_until;
        if ($owner?->paid_until?->isFuture() && $owner?->complimentary_until?->isFuture() && ($owner->billing_plan_slug ?: 'paid') === ($owner->complimentary_plan_slug ?: 'paid') && $owner->paid_until->greaterThan($until)) {
            $until = $owner->paid_until;
        }

        return [
            'plan' => $paid ? 'paid' : 'free',
            'paid_until' => $until?->toIso8601String(),
            'trial' => [
                'can_start' => ! $complimentary && $user->isOwner() && $user->is_active && $user->trial_eligible && ! $user->trial_started_at,
                'active' => (bool) ($user->is_active && $owner?->is_active && $owner->trial_ends_at?->isFuture()),
                'started_at' => $owner?->trial_started_at?->toIso8601String(),
                'ends_at' => $owner?->trial_ends_at?->toIso8601String(),
            ],
            'payment_plan_slug' => $owner?->billing_plan_slug ?: 'paid',
            'payment_paid_until' => $owner?->paid_until?->toIso8601String(),
            'complimentary_active' => $complimentary,
            'complimentary_until' => $owner?->complimentary_until?->toIso8601String(),
            'plan_slug' => $plan['slug'], 'plan_name' => $plan['name'],
            'interval' => $owner?->billing_interval,
            'is_owner' => $user->isOwner(),
            'currency' => config('billing.currency'),
            'prices' => app(PlanCatalog::class)->prices($plan['slug']),
            'storage_limit_bytes' => $paid ? $this->storageLimit($user) : 0,
            'storage_used_bytes' => $this->usedStorage($user),
            'additional_members' => $paid ? $plan['additional_members'] : 0,
            'studio_live' => [...$plan['studio_live'], 'enabled' => $complimentary || $owner?->studio_live_until !== null,
                'can_manage' => ! $complimentary && $user->isOwner() && $user->is_active && ($owner->trial_ends_at?->isFuture() || $owner->paid_until?->isFuture() || $owner->complimentary_until?->isFuture()) && in_array('video', $plan['features'], true), 'ends_at' => $owner?->studio_live_until?->toIso8601String()],
            'features' => collect(['live_inputs', 'song', 'lower_third', 'excerpt', 'ticker', 'video', 'file', 'transcribe', 'bible', 'team', 'companion'])->mapWithKeys(fn ($feature) => [$feature => $this->allows($user, $feature)])->all(),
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
        $liveBlocked = false;
        foreach (['background', 'prepared_media'] as $field) {
            if (($payload[$field]['kind'] ?? null) === 'live_input' && (! $user || ! $this->allows($user, 'live_inputs'))) {
                $payload[$field] = null;
                if ($field === 'background' && isset($payload['audio'])) {
                    $payload['audio'] = [...$payload['audio'], 'clip_available' => false, 'clip_status' => 'none', 'ducking' => false, 'main_restored' => false];
                }
                $liveBlocked = true;
            }
        }
        if (! config('billing.enforce')) {
            return $payload;
        }
        $payload['entitlement'] = ($user && $this->paid($user) ? 'paid' : 'free').(config('billing.bible_enabled') ? '-bible' : '-no-bible').($liveBlocked ? '-no-camera' : '');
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
