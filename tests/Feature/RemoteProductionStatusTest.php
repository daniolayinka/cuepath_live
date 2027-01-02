<?php

namespace Tests\Feature;

use App\Models\StudioState;
use App\Models\User;
use App\RemoteProductionStatus;
use Tests\TestCase;

class RemoteProductionStatusTest extends TestCase
{
    public function test_status_uses_observations_from_the_target_operator(): void
    {
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $owner = User::factory()->create(['paid_until' => now()->addMonth()]);
        $other = User::factory()->create(['paid_until' => now()->addMonth()]);
        $state = StudioState::forUser($owner);
        RemoteProductionStatus::observe($other->id, 'recording', 'Recording');
        $read = '/studio/companion/state?include_library=0';
        $this->actingAs($owner)->getJson($read)->assertOk()
            ->assertJsonPath('production_status.studio', null)
            ->assertJsonPath('production_status.recording', null)
            ->assertJsonPath('production_status.stream', null)
            ->assertJsonPath('production_status.camera', null);
        $this->getJson('/studio/library?studio_presence=1')->assertOk();
        $lastConfirmed = $this->getJson($read)->assertOk()->assertJsonPath('production_status.studio.label', 'Connected')
            ->json('production_status.studio.at');
        $this->travel(25)->seconds();
        $this->getJson($read)->assertOk()->assertJsonPath('production_status.studio.at', $lastConfirmed);
        $this->assertSame($state->revision, $state->fresh()->revision);
    }
}
