<?php

namespace Tests\Feature;

use App\Models\GraphicItem;
use App\Models\StudioState;
use App\Models\User;
use App\ProgrammeLink;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProgrammeLinkTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->actingAs(User::factory()->create(['name' => 'New Tribes Assembly', 'email' => 'NewtribesOnline@example.test']));
    }

    public function test_receivers_share_a_cancellable_countdown_before_manual_shutdown(): void
    {
        $state = StudioState::forUser();
        $access = '/studio/output/access';
        $feed = route('output.state', $state->output_token).'?revision='.$state->revision;
        $body = ['action' => 'countdown', 'operator' => $state->user_id, 'stream' => null, 'recording' => null, 'stop_stream' => false, 'stop_recording' => false];
        $deadline = $this->patchJson($access, $body)->assertOk()->json('deadline');
        $this->getJson($feed)->assertOk()->assertJsonPath('output_closing_at', $deadline);
        $this->patchJson($access, [...$body, 'action' => 'close', 'deadline' => $deadline])->assertConflict();
        $this->patchJson($access, [...$body, 'action' => 'cancel', 'deadline' => $deadline])->assertOk();
        $this->getJson($feed)->assertOk()->assertJsonPath('output_closing_at', null);
        $this->travel(1)->seconds();
        $next = $this->patchJson($access, $body)->assertOk()->json('deadline');
        $this->travel(5)->seconds();
        $this->patchJson($access, [...$body, 'action' => 'close', 'deadline' => $deadline])->assertConflict();
        $this->patchJson($access, [...$body, 'action' => 'close', 'deadline' => $next])->assertOk();
        $this->getJson($feed)->assertStatus(423);
    }

    public function test_one_address_survives_shutdown_and_reopen_but_is_revoked_on_replacement(): void
    {
        $state = StudioState::forUser();
        $url = ProgrammeLink::address($state);
        $this->assertMatchesRegularExpression('~/newtribesonline-[a-z2-9]{6}$~', $url);
        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->component('Output')->where('token', $state->output_token));
        $endpoint = route('output.state', $state->output_token);
        $control = ['action' => 'close', 'operator' => $state->user_id, 'stream' => null, 'recording' => null, 'stop_stream' => false, 'stop_recording' => false];
        $this->patchJson('/studio/output/access', $control)->assertOk()->assertJsonPath('closed', true);
        $this->getJson($endpoint)->assertStatus(423);
        $this->get(route('projector', $state->output_token))->assertInertia(fn ($page) => $page->where('initial', null));
        $this->patchJson('/studio/output/access', [...$control, 'action' => 'reopen'])->assertOk();
        $this->getJson($endpoint)->assertOk();
        $this->assertSame($url, ProgrammeLink::address($state->refresh()));
        $replacement = $this->postJson('/studio/output/regenerate')->assertOk()->json('url');
        $this->assertMatchesRegularExpression('~/newtribesonline-[a-z2-9]{6}$~', $replacement);
        $this->assertDatabaseHas('programme_link_names', ['alias' => basename($url)]);
        $this->get($url)->assertNotFound();
        $this->getJson($endpoint)->assertNotFound();
    }

    public function test_close_clears_live_and_a_new_take_restores_the_same_output(): void
    {
        $state = StudioState::forUser();
        $url = ProgrammeLink::address($state);
        $cue = GraphicItem::factory()->make()->only('kind', 'title', 'config', 'sections');
        $this->postJson('/studio/live', $cue)->assertOk();
        $state->update(['ticker' => ['name' => 'Announcements'], 'logo_overlay' => ['enabled' => true]]);
        $command = ['action' => 'countdown', 'operator' => $state->user_id, 'stream' => null, 'recording' => null, 'stop_stream' => false, 'stop_recording' => false];
        $access = '/studio/output/access';
        $deadline = $this->patchJson($access, $command)->assertOk()->json('deadline');
        $this->postJson('/studio/live', $cue)->assertOk();
        $this->travel(5)->seconds();
        $this->patchJson($access, [...$command, 'action' => 'close', 'deadline' => $deadline])->assertConflict();
        $deadline = $this->patchJson($access, $command)->assertOk()->json('deadline');
        $this->travel(5)->seconds();
        $this->patchJson($access, [...$command, 'action' => 'close', 'deadline' => $deadline])
            ->assertOk()->assertJsonPath('closed', true)->assertJsonPath('has_live', false);
        $this->assertNull($state->refresh()->snapshot);
        $this->assertNull($state->ticker);
        $this->assertFalse($state->logo_overlay['enabled']);
        $this->postJson('/studio/live', $cue)->assertOk();
        $this->getJson($access)->assertOk()->assertJsonPath('closed', false)->assertJsonPath('has_live', true);
        $this->assertSame($url, ProgrammeLink::address($state->refresh()));
    }

    public function test_only_the_controller_extends_the_idle_deadline(): void
    {
        $state = StudioState::forUser();
        $endpoint = route('output.state', $state->output_token);
        $this->travel(14)->minutes();
        $this->getJson($endpoint.'?studio_monitor=1')->assertOk();
        $this->travel(14)->minutes();
        $this->getJson($endpoint)->assertOk();
        $this->travel(2)->minutes();
        $this->getJson($endpoint)->assertStatus(423);
        $this->getJson($endpoint.'?studio_monitor=1')->assertOk();
        $this->getJson($endpoint)->assertStatus(423);
    }

    public function test_a_running_stream_keeps_the_link_open_and_stops_only_when_selected(): void
    {
        $state = StudioState::forUser();
        $stream = (string) Str::uuid();
        $state->update(['programme_stream_active' => true, 'programme_stream' => [
            'generation' => $stream, 'status' => 'sending', 'id' => 'egress-job',
            'destination' => 'youtube', 'profile' => '720p30', 'started' => time(), 'attempts' => 1,
            'output' => hash('sha256', $state->output_token),
        ]]);
        Http::fake([
            '*/ListEgress' => Http::response(['items' => [['egress_id' => 'egress-job', 'status' => 'EGRESS_ACTIVE']]]),
            '*/StopEgress' => Http::response([]),
        ]);
        config(['studio-audio.url' => 'wss://stream.example.test', 'studio-audio.key' => 'test', 'studio-audio.secret' => 'test']);
        $this->travel(16)->minutes();
        $this->getJson(route('output.state', $state->output_token))->assertOk();
        $body = ['action' => 'close', 'operator' => $state->user_id, 'stream' => $stream, 'recording' => null, 'stop_stream' => false, 'stop_recording' => false];
        $this->patchJson('/studio/output/access', $body)->assertOk();
        Http::assertNothingSent();
        $this->patchJson('/studio/output/access', [...$body, 'action' => 'reopen'])->assertOk();
        $this->patchJson('/studio/output/access', [...$body, 'stop_stream' => true])->assertOk();
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/StopEgress') && $request['egress_id'] === 'egress-job');
    }

    public function test_a_lost_remote_pairing_cannot_close_the_personal_output(): void
    {
        $state = StudioState::forUser();
        $this->withSession(['companion_pairing' => (string) Str::uuid()])
            ->patchJson('/studio/companion/output/access', ['action' => 'close'])->assertConflict();
        $this->assertFalse(ProgrammeLink::closed($state->refresh()));
    }

    public function test_a_recording_can_finish_through_its_private_renderer_while_receivers_are_closed(): void
    {
        $state = StudioState::forUser();
        $session = (string) Str::uuid();
        Cache::put('programme-active-recording-'.$state->id, $session);
        $body = ['action' => 'close', 'operator' => $state->user_id, 'stream' => null, 'recording' => $session, 'stop_stream' => false, 'stop_recording' => false];
        $this->patchJson('/studio/output/access', [...$body, 'recording' => null])->assertConflict();
        $this->patchJson('/studio/output/access', $body)->assertOk();
        $this->assertFalse(Cache::has('programme-record-stop-'.$state->user_id.'-'.$session));
        $this->get(route('output', $state->output_token).'?renderer=1')->assertOk();
        $this->getJson(route('output.state', $state->output_token))->assertStatus(423);
        $this->get(ProgrammeLink::rendererUrl($state, config('app.url'), ['renderer' => 1]))->assertOk();
        $this->getJson(route('output.state', $state->output_token))->assertOk();
        $this->patchJson('/studio/output/access', [...$body, 'stop_recording' => true])->assertOk();
        $this->assertTrue(Cache::has('programme-record-stop-'.$state->user_id.'-'.$session));
    }
}
