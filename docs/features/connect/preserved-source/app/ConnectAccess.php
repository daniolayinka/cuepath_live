<?php

namespace App;

use App\Models\ConnectCommunity;
use App\Models\ConnectMeeting;
use App\Models\ConnectMembership;
use App\Models\User;

class ConnectAccess
{
    public function enabled(): void
    {
        abort_unless(config('connect.enabled'), 404);
    }

    public function canManage(User $user, ConnectCommunity $community): bool
    {
        $owner = app(WorkspaceAccess::class)->owner($user);

        return $user->is_active && $owner?->is_active && $user->workspaceId() === $community->workspace_id
            && ($user->isOwner() || app(WorkspaceAccess::class)->allows($user, 'team'));
    }

    public function manage(User $user, ConnectCommunity $community): void
    {
        $this->enabled();
        abort_unless($this->canManage($user, $community), 403, 'Only this workspace team can manage its Community.');
    }

    public function create(User $user): void
    {
        $this->enabled();
        $access = app(WorkspaceAccess::class);
        $owner = $access->owner($user);
        abort_unless($owner && $user->is_active && $owner->is_active, 403);
        abort_unless($user->isOwner() || $access->allows($user, 'team'), 403);
        abort_unless($access->paid($owner) && (in_array($access->plan($owner)['slug'], config('connect.premium_plan_slugs'), true)
            || in_array('connect', $access->plan($owner)['features'], true)), 403, 'Community creation requires a Premium plan with Connect.');
    }

    public function member(User $user, ConnectCommunity $community): ConnectMembership
    {
        $this->enabled();
        abort_unless($user->is_active, 403);
        $membership = ConnectMembership::where('community_id', $community->id)->where('user_id', $user->id)->first();
        abort_unless($membership?->status === 'active', 403, 'Join this Community to attend its Meetings.');

        return $membership;
    }

    public function capacity(): int
    {
        $capacity = filter_var(config('connect.participant_limit'), FILTER_VALIDATE_INT);
        abort_unless($capacity && $capacity > 0 && $capacity <= 100000, 503, 'Meeting capacity must be configured before Meetings can start.');

        return $capacity;
    }

    public function mediaHealthy(ConnectMeeting $meeting): bool
    {
        return $meeting->media_status === 'ready' && $meeting->media_heartbeat_at?->gt(now()->subSeconds(config('connect.media_stale_seconds')));
    }
}
