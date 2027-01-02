<?php

namespace App\Events;

use App\Models\StudioState;
use App\Models\User;
use App\ProgrammeLink;
use App\WorkspaceAccess;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class LiveStateChanged implements ShouldBroadcastNow
{
    public function __construct(public string $token, public array $payload, public bool $revoked = false) {}

    public function broadcastOn(): array
    {
        return [new Channel('output.'.$this->token)];
    }

    public function broadcastAs(): string
    {
        return $this->revoked ? 'output.revoked' : 'live.changed';
    }

    public function broadcastWith(): array
    {
        if ($this->revoked) {
            return $this->payload;
        }
        $state = StudioState::where('output_token', $this->token)->first();

        if ($state && ProgrammeLink::closed($state)) {
            return ['outputs_closed' => true];
        }

        return app(WorkspaceAccess::class)->filterOutput($state ? User::find($state->user_id) : null, $this->payload);
    }
}
