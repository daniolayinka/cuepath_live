<?php

namespace Tests\Feature;

use App\Events\LiveStateChanged;
use App\Models\StudioState;
use App\Models\TickerGroup;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class TickerWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        Event::fake([LiveStateChanged::class]);
    }

    private function owner(): User
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        StudioState::forUser($user);

        return $user;
    }

    public function test_content_editing_preserves_settings_output_and_revision_conflicts(): void
    {
        $user = $this->owner();
        $body = $this->groupData();
        $group = $this->postJson('/studio/ticker/groups', $body)->assertCreated()->json();
        $state = StudioState::forUser($user);
        $before = $state->only(['snapshot', 'ticker', 'revision']);
        $body['name'] = 'Edited announcements';
        $body['revision'] = $group['revision'];
        $body['config']['speed'] = 180;
        $this->patchJson('/studio/ticker/groups/'.$group['id'].'/content', $body)->assertOk()->assertJsonPath('name', 'Edited announcements')->assertJsonPath('config.speed', $group['config']['speed']);
        $this->patchJson('/studio/ticker/groups/'.$group['id'].'/content', $body)->assertConflict();
        $this->assertEquals($before, $state->fresh()->only(['snapshot', 'ticker', 'revision']));
        $body['revision']++;
        $this->patchJson('/studio/ticker/groups/'.$group['id'].'/appearance', $body)->assertOk()->assertJsonPath('config.speed', 180)->assertJsonPath('name', 'Edited announcements');
        $this->actingAs(User::factory()->create());
        $this->patchJson('/studio/ticker/groups/'.$group['id'].'/content', $body)->assertNotFound();
    }

    private function groupData(): array
    {
        return TickerGroup::factory()->make(['user_id' => auth()->id()])->only('name', 'messages', 'config');
    }

    public function test_groups_require_authentication_and_validate_messages_and_design(): void
    {
        $this->getJson('/studio/ticker/groups')->assertUnauthorized();
        $this->postJson('/studio/ticker/live')->assertUnauthorized();
        $this->owner();
        $data = $this->groupData();
        $this->postJson('/studio/ticker/groups', [...$data, 'config' => [...$data['config'], 'speed' => 0]])->assertUnprocessable();
        $this->postJson('/studio/ticker/groups', [...$data, 'config' => [...$data['config'], 'font_family' => 'url(evil)']])->assertUnprocessable();
        $this->postJson('/studio/ticker/groups', [...$data, 'config' => [...$data['config'], 'position' => 'middle']])->assertUnprocessable();
        $this->postJson('/studio/ticker/groups', [...$data, 'messages' => [$data['messages'][0], $data['messages'][0]]])->assertUnprocessable();
        $empty = $this->postJson('/studio/ticker/groups', [...$data, 'messages' => []])->assertCreated()->json('id');
        $this->postJson('/studio/ticker/live', ['group_id' => $empty, 'revision' => 1, 'text_width' => 500])->assertUnprocessable();
    }

    public function test_publishing_and_controlling_ticker_does_not_change_graphics_or_background(): void
    {
        $owner = $this->owner();
        $state = StudioState::forUser($owner);
        $state->update(['snapshot' => ['kind' => 'excerpt', 'body' => 'Keep the words'], 'background' => ['id' => 'keep-video', 'playing' => true, 'anchor_at' => 123]]);
        $before = $state->fresh();
        $group = $this->postJson('/studio/ticker/groups', $this->groupData())->assertCreated()->assertJsonPath('revision', 1)->json();
        $published = $this->postJson('/studio/ticker/live', ['group_id' => $group['id'], 'revision' => 1, 'text_width' => 600])->assertOk()->assertJsonPath('ticker.playing', true)->json('ticker');
        $this->assertSame($before->snapshot, $state->fresh()->snapshot);
        $this->assertSame($before->background, $state->fresh()->background);
        $published['anchor_at'] = (int) round(microtime(true) * 1000) - 5000;
        $state->update(['ticker' => $published]);
        $paused = $this->patchJson('/studio/ticker/live', ['action' => 'pause', 'playback_id' => $published['playback_id']])->assertOk()->assertJsonPath('ticker.playing', false)->json('ticker');
        $this->assertGreaterThanOrEqual(400, $paused['offset']);
        $resumed = $this->patchJson('/studio/ticker/live', ['action' => 'play', 'playback_id' => $published['playback_id']])->assertOk()->assertJsonPath('ticker.playing', true)->json('ticker');
        $this->assertEquals($paused['offset'], $resumed['offset']);
        $this->deleteJson('/studio/live')->assertOk()->assertJsonPath('ticker.playback_id', $published['playback_id']);
        $this->deleteJson('/studio/ticker/live')->assertOk()->assertJsonPath('ticker', null)->assertJsonPath('background.id', 'keep-video');
    }

    public function test_sending_one_saved_message_keeps_the_group_and_live_slide(): void
    {
        $state = StudioState::forUser($this->owner());
        $state->update(['snapshot' => ['kind' => 'excerpt', 'body' => 'Current slide']]);
        $body = $this->groupData();
        $body['messages'][] = ['id' => (string) Str::uuid(), 'body' => 'Second announcement'];
        $group = $this->postJson('/studio/ticker/groups', $body)->assertCreated()->json();
        $take = ['group_id' => $group['id'], 'revision' => 1, 'text_width' => 320];
        $this->postJson('/studio/ticker/live', [...$take, 'message_id' => (string) Str::uuid()])->assertUnprocessable();
        $this->postJson('/studio/ticker/live', [...$take, 'message_id' => $group['messages'][1]['id']])->assertOk()
            ->assertJsonPath('ticker.messages', [$group['messages'][1]])->assertJsonPath('snapshot.body', 'Current slide');
        $this->postJson('/studio/ticker/live', $take)->assertOk()->assertJsonPath('ticker.messages', $group['messages']);
    }

    public function test_editing_deleting_and_stale_controls_preserve_the_published_copy(): void
    {
        $this->owner();
        $data = $this->groupData();
        $group = $this->postJson('/studio/ticker/groups', $data)->json();
        $live = $this->postJson('/studio/ticker/live', ['group_id' => $group['id'], 'revision' => 1, 'text_width' => 600])->json('ticker');
        $updated = [...$data, 'revision' => 1, 'name' => 'Changed group', 'config' => [...$data['config'], 'speed' => 120]];
        $this->putJson('/studio/ticker/groups/'.$group['id'], $updated)->assertOk()->assertJsonPath('revision', 2);
        $this->putJson('/studio/ticker/groups/'.$group['id'], $updated)->assertConflict();
        $state = StudioState::forUser();
        $this->getJson("/output/$state->output_token/state")->assertJsonPath('ticker.name', $data['name'])->assertJsonPath('ticker.config.speed', 80);
        $this->postJson('/studio/ticker/live', ['group_id' => $group['id'], 'revision' => 1, 'text_width' => 600])->assertConflict();
        $this->postJson('/studio/ticker/live', ['group_id' => $group['id'], 'revision' => 2, 'text_width' => 600])->assertOk()->assertJsonPath('ticker.name', 'Changed group');
        $this->patchJson('/studio/ticker/live', ['action' => 'pause', 'playback_id' => $live['playback_id']])->assertConflict();
        $this->deleteJson('/studio/ticker/groups/'.$group['id'])->assertOk();
        $this->getJson("/output/$state->output_token/state")->assertJsonPath('ticker.name', 'Changed group');
    }

    public function test_members_share_groups_but_each_member_has_an_independent_ticker_output(): void
    {
        $owner = $this->owner();
        $group = $this->postJson('/studio/ticker/groups', $this->groupData())->json();
        $this->postJson('/studio/ticker/live', ['group_id' => $group['id'], 'revision' => 1, 'text_width' => 600])->assertOk();
        $ownerState = StudioState::forUser($owner);
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        $this->actingAs($member);
        $this->getJson('/studio/ticker/groups')->assertJsonPath('0.id', $group['id']);
        $this->postJson('/studio/ticker/live', ['group_id' => $group['id'], 'revision' => 1, 'text_width' => 600])->assertOk();
        $this->deleteJson('/studio/ticker/live')->assertOk();
        $this->assertNotNull($ownerState->fresh()->ticker);
        $this->assertNull(StudioState::forUser($member)->ticker);
        $this->actingAs(User::factory()->create());
        $this->getJson('/studio/ticker/groups')->assertExactJson([]);
        $this->postJson('/studio/ticker/live', ['group_id' => $group['id'], 'revision' => 1, 'text_width' => 600])->assertNotFound();
        $this->putJson('/studio/ticker/groups/'.$group['id'], [])->assertNotFound();
        $this->deleteJson('/studio/ticker/groups/'.$group['id'])->assertNotFound();
    }
}
