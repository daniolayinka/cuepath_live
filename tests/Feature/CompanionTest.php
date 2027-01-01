<?php

namespace Tests\Feature;

use App\Events\LiveStateChanged;
use App\Models\GraphicItem;
use App\Models\LogoAsset;
use App\Models\MediaAsset;
use App\Models\StudioState;
use App\Models\TickerGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class CompanionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        config(['billing.enforce' => true]);
        Event::fake([LiveStateChanged::class]);
    }

    private function paid(): User
    {
        return User::factory()->create(['paid_until' => now()->addMonth()]);
    }

    public function test_tv_code_is_single_use_and_pairs_only_the_existing_live_projector(): void
    {
        $display = $this->get('/tv')->assertOk();
        $code = $display->viewData('code');
        $secret = $display->viewData('secret');
        $this->withHeader('X-CuePath-Display', $secret)->getJson('/tv/status')->assertOk()->assertJsonPath('projector', null);
        $this->postJson('/studio/companion/display', ['code' => $code])->assertUnauthorized();
        $this->actingAs($this->paid());
        $state = StudioState::forUser(auth()->user());
        $revision = $state->revision;
        $this->postJson('/studio/companion/display', ['code' => strtolower($code)])->assertOk();
        $this->postJson('/studio/companion/display', ['code' => $code])->assertUnprocessable();
        $this->withHeader('X-CuePath-Display', str_repeat('A', 48))->getJson('/tv/status')->assertOk()->assertJsonPath('projector', null);
        $this->withHeader('X-CuePath-Display', $secret)->getJson('/tv/status')->assertOk()->assertJsonPath('projector', route('projector', ['token' => $state->output_token, 'display' => 1]));
        $this->assertSame($revision, $state->fresh()->revision);
        Event::assertNotDispatched(LiveStateChanged::class);
    }

    public function test_studio_tv_pairing_uses_the_signed_in_operators_projector(): void
    {
        $display = $this->get('/tv');
        $code = $display->viewData('code');
        $this->postJson('/studio/display', ['code' => $code])->assertUnauthorized();
        $operator = $this->paid();
        $state = StudioState::forUser($operator);
        $this->actingAs($operator)->withSession(['companion_pairing' => 'unused-session'])->postJson('/studio/display', ['code' => $code])->assertOk();
        $this->withHeader('X-CuePath-Display', $display->viewData('secret'))->getJson('/tv/status')->assertJsonPath('projector', route('projector', ['token' => $state->output_token, 'display' => 1]));
        $this->postJson('/studio/display', ['code' => $code])->assertUnprocessable();
        $this->assertSame($state->revision, $state->fresh()->revision);
        Event::assertNotDispatched(LiveStateChanged::class);
    }

    public function test_expired_tv_codes_cannot_be_claimed(): void
    {
        $code = $this->get('/tv')->viewData('code');
        $this->actingAs($this->paid());
        $this->travel(6)->minutes();
        $this->postJson('/studio/companion/display', ['code' => $code])->assertUnprocessable();
    }

    public function test_free_and_anonymous_users_cannot_control_paid_companion(): void
    {
        $this->get('/companion')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/companion')->assertForbidden();
        $this->postJson('/studio/companion/control', ['action' => 'clear', 'expected_revision' => 0])->assertForbidden();
    }

    public function test_song_selection_and_advancing_are_authoritative_and_reject_stale_commands(): void
    {
        $user = $this->paid();
        $song = GraphicItem::factory()->create(['user_id' => $user->id, 'kind' => 'song', 'title' => 'Test song', 'sections' => [['label' => 'Verse', 'text' => 'First verse'], ['label' => 'Chorus', 'text' => 'Second verse']]]);
        $this->actingAs($user);
        $this->putJson('/studio/worship-background', ['source' => 'bible', 'background' => '#654321'])->assertOk();
        $state = $this->getJson('/studio/companion/state')->assertOk()->json();
        $response = $this->postJson('/studio/companion/control', ['action' => 'item', 'item_id' => $song->id, 'expected_revision' => $state['live']['revision']])->assertOk();
        $response->assertJsonPath('live.snapshot.background', '#654321')->assertJsonPath('live.snapshot.body', 'Test song')->assertJsonPath('cursor.count', 3);
        $logo = LogoAsset::create(['user_id' => $user->id, 'name' => 'Overlay', 'path' => 'logos/overlay.png']);
        $overlay = ['enabled' => true, 'logo_id' => $logo->id, 'corner' => 'top-right', 'avoid_ticker' => true];
        $revision = $this->putJson('/studio/branding/overlay', $overlay)->assertOk()->json('revision');
        $this->getJson('/studio/companion/state')->assertOk()->assertJsonPath('live.logo_overlay.url', $logo->url)->assertJsonPath('cursor.revision', $revision)->assertJsonPath('cursor.index', 0);

        $this->postJson('/studio/companion/control', ['action' => 'next', 'expected_revision' => $revision])->assertOk()->assertJsonPath('live.snapshot.body', 'First verse')->assertJsonPath('live.snapshot.background', '#654321');
        $this->postJson('/studio/companion/control', ['action' => 'next', 'expected_revision' => $revision])->assertConflict();
        $current = StudioState::forUser($user);
        $current->update(['revision' => $current->revision + 1]);
        $revision = $this->putJson('/studio/branding/overlay', $overlay)->assertOk()->json('revision');
        $this->postJson('/studio/companion/control', ['action' => 'next', 'expected_revision' => $revision])->assertConflict();
    }

    public function test_slide_jump_requires_the_previewed_output_revision_and_source(): void
    {
        $user = $this->paid();
        $song = GraphicItem::factory()->create(['user_id' => $user->id, 'kind' => 'song', 'sections' => [['label' => 'One', 'text' => 'A'], ['label' => 'Two', 'text' => 'B']]]);
        $this->actingAs($user);
        $url = '/studio/companion/control';
        $this->postJson($url, ['action' => 'item', 'expected_revision' => 0, 'item_id' => $song->id])->assertOk();
        $jump = ['action' => 'jump', 'expected_operator' => $user->id, 'source_type' => 'item', 'source_id' => (string) $song->id, 'expected_revision' => 1, 'index' => 2];
        $this->postJson($url, [...$jump, 'source_id' => 'other'])->assertConflict();
        $this->postJson($url, [...$jump, 'expected_operator' => $user->id + 1])->assertConflict();
        $this->postJson($url, [...$jump, 'index' => 3])->assertUnprocessable();
        $this->postJson($url, $jump)->assertOk()->assertJsonPath('cursor.index', 2);
        $this->postJson($url, $jump)->assertConflict();
        $this->postJson($url, [...$jump, 'expected_revision' => 2, 'index' => 0])->assertOk()->assertJsonPath('cursor.index', 0);
    }

    public function test_pairing_is_one_use_workspace_scoped_revocable_and_controls_the_target_only(): void
    {
        $owner = $this->paid();
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        $other = $this->paid();
        $this->actingAs($owner);
        $ownerState = StudioState::forUser($owner);
        $code = $this->postJson('/studio/companion/code')->assertOk()->json('code');
        $this->actingAs($other)->postJson('/studio/companion/pair', ['code' => $code])->assertUnprocessable();
        $this->actingAs($member)->postJson('/studio/companion/pair', ['code' => strtolower($code)])->assertOk();
        $this->postJson('/studio/companion/pair', ['code' => $code])->assertUnprocessable();
        $group = TickerGroup::factory()->create(['user_id' => $owner->id]);
        $foreign = TickerGroup::factory()->create(['user_id' => $other->id]);
        $this->getJson('/studio/companion/state')->assertJsonPath('ticker_groups.0.id', $group->id)->assertJsonMissing(['id' => $foreign->id]);
        $cursor = ['type' => 'item', 'id' => 7, 'index' => 1, 'count' => 3, 'revision' => $ownerState->revision];
        $ownerState->update(['companion_cursor' => $cursor, 'snapshot' => ['kind' => 'excerpt', 'body' => 'Current slide']]);
        $take = ['action' => 'ticker', 'group_id' => $group->id, 'group_revision' => 1, 'text_width' => 450, 'expected_revision' => $ownerState->revision];
        $this->postJson('/studio/companion/control', [...$take, 'group_id' => $foreign->id])->assertNotFound();
        $this->postJson('/studio/companion/control', [...$take, 'group_revision' => 2])->assertConflict();
        $revision = $this->postJson('/studio/companion/control', $take)->assertOk()->assertJsonPath('live.ticker.config', $group->config)
            ->assertJsonPath('live.ticker.messages', $group->messages)->assertJsonPath('live.snapshot.body', 'Current slide')
            ->assertJsonPath('cursor.index', 1)->assertJsonPath('cursor.revision', $ownerState->revision + 1)->json('live.revision');
        $this->assertNull(StudioState::forUser($member)->ticker);
        $this->postJson('/studio/companion/control', ['action' => 'stop_ticker', 'expected_revision' => $revision])->assertOk()->assertJsonPath('live.ticker', null)->assertJsonPath('live.snapshot.body', 'Current slide');
        $pairing = DB::table('companion_pairings')->first();
        $this->actingAs($other)->deleteJson('/studio/companion/pair/'.$pairing->id)->assertNotFound();
        $this->actingAs($owner)->deleteJson('/studio/companion/pair/'.$pairing->id)->assertOk();
        $this->actingAs($member)->getJson('/studio/companion/state')->assertConflict();
        $this->deleteJson('/studio/companion/pair')->assertOk();
        $this->getJson('/studio/companion/state')->assertOk()->assertJsonPath('paired', false);
    }

    public function test_expired_codes_and_removed_team_access_cannot_control_an_output(): void
    {
        $owner = $this->paid();
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        $code = $this->actingAs($owner)->postJson('/studio/companion/code')->json('code');
        $this->travel(6)->minutes();
        $this->actingAs($member)->postJson('/studio/companion/pair', ['code' => $code])->assertUnprocessable();
        $owner->forceFill(['paid_until' => now()->subMinute()])->save();
        $this->getJson('/studio/companion/state')->assertForbidden();
    }

    public function test_foreign_content_and_arbitrary_target_ids_are_rejected_and_documents_advance(): void
    {
        $user = $this->paid();
        $other = $this->paid();
        $asset = MediaAsset::create(['group_id' => $this->mediaGroupId('file', $user->id), 'user_id' => $user->id, 'title' => 'Document', 'kind' => 'docx', 'source' => 'r2', 'status' => 'ready', 'metadata' => ['pages' => 2, 'page_texts' => ['One', 'Two'], 'font_size' => 52]]);
        $foreign = GraphicItem::factory()->create(['user_id' => $other->id]);
        $this->actingAs($user);
        $state = StudioState::forUser($user);
        $this->postJson('/studio/companion/control', ['action' => 'clear', 'target_user_id' => $other->id, 'expected_revision' => $state->revision])->assertUnprocessable();
        $this->postJson('/studio/companion/control', ['action' => 'item', 'item_id' => $foreign->id, 'expected_revision' => $state->revision])->assertNotFound();
        $first = $this->postJson('/studio/companion/control', ['action' => 'media', 'asset_id' => $asset->id, 'expected_revision' => $state->revision])->assertOk()->assertJsonPath('live.background.page', 1);
        $second = $this->postJson('/studio/companion/control', ['action' => 'next', 'expected_revision' => $first->json('live.revision')])->assertOk()->assertJsonPath('live.background.page', 2);
        $this->postJson('/studio/companion/control', ['action' => 'next', 'expected_revision' => $second->json('live.revision')])->assertUnprocessable();
    }
}
