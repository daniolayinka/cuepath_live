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
        if (! config('billing.enforce')) {
            return true;
        }
        $owner = $this->owner($user);

        return $user->is_active && $owner?->is_active && $owner->paid_until?->isFuture();
    }

    public function allows(User $user, string $feature): bool
    {
        if ($feature === 'bible' && ! config('billing.bible_enabled')) {
            return false;
        }
        if ($feature === 'song' && $user->isOwner()) {
            return $user->is_active;
        }

        return $this->paid($user);
    }

    public function requireFeature(User $user, string $feature): void
    {
        abort_unless($this->allows($user, $feature), 403, $feature === 'bible' && ! config('billing.bible_enabled') ? 'Bible access is not available yet.' : 'This feature requires an active CuePath Paid plan.');
    }

    public function storageLimit(): int
    {
        return min((int) config('media.library_limit_bytes'), (int) config('billing.storage_bytes'));
    }

    public function usedStorage(User $user): int
    {
        return (int) MediaAsset::where('user_id', $user->workspaceId())->where('source', 'r2')->sum('size');
    }

    public function requireSeat(User $owner, ?int $exceptMember = null, ?string $exceptInvitation = null): void
    {
        if (! config('billing.enforce')) {
            return;
        }
        $this->requireFeature($owner, 'team');
        $members = User::where('account_owner_id', $owner->id)->where('is_active', true)->when($exceptMember, fn ($query) => $query->whereKeyNot($exceptMember))->count();
        $pending = DB::table('team_invitations')->where('owner_id', $owner->id)->whereNull('accepted_at')->where('expires_at', '>', now())->when($exceptInvitation, fn ($query) => $query->where('id', '!=', $exceptInvitation))->count();
        abort_if($members + $pending >= config('billing.additional_members'), 422, 'Your plan includes two additional team members. Remove a member or cancel an invitation to free a seat.');
    }

    public function summary(User $user): array
    {
        $owner = $this->owner($user);
        $paid = $this->paid($user);

        return [
            'plan' => $paid ? 'paid' : 'free',
            'paid_until' => $owner?->paid_until?->toIso8601String(),
            'interval' => $owner?->billing_interval,
            'is_owner' => $user->isOwner(),
            'currency' => config('billing.currency'),
            'prices' => config('billing.prices'),
            'storage_limit_bytes' => $paid ? $this->storageLimit() : 0,
            'storage_used_bytes' => $this->usedStorage($user),
            'additional_members' => $paid ? config('billing.additional_members') : 0,
            'features' => collect(['song', 'lower_third', 'excerpt', 'ticker', 'video', 'file', 'transcribe', 'bible', 'team', 'companion'])->mapWithKeys(fn ($feature) => [$feature => $this->allows($user, $feature)])->all(),
        ];
    }

    public function filterOutput(?User $user, array $payload): array
    {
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

            return $payload;
        }
        if (isset($payload['snapshot']['kind']) && ! $this->allows($user, $payload['snapshot']['kind'])) {
            $payload['snapshot'] = null;
        }
        if (! $this->paid($user)) {
            $payload['ticker'] = null;
            $payload['background'] = null;
            $payload['prepared_media'] = null;
        }

        return $payload;
    }
}
