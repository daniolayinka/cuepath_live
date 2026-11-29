<?php

namespace App\Events;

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
        return $this->payload;
    }
}
