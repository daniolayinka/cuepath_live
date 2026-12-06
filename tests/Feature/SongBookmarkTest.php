<?php

namespace Tests\Feature;

use App\Models\GraphicItem;
use App\Models\StudioState;
use App\Models\User;
use Tests\TestCase;

class SongBookmarkTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
    }

    public function test_bookmarks_are_personal_persistent_and_do_not_change_live_output(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        $song = GraphicItem::factory()->create(['user_id' => $owner->id, 'kind' => 'song']);
        $this->actingAs($member);
        $state = StudioState::forUser($member);
        $before = $state->fresh()->livePayload();
        $url = '/studio/items/'.$song->id.'/bookmark';
        $this->putJson($url, ['bookmarked' => true])->assertOk()->assertJsonPath('bookmarked', true);
        $this->putJson($url, ['bookmarked' => true])->assertOk();
        $this->assertDatabaseCount('song_bookmarks', 1);
        $this->getJson('/studio/library')->assertJsonPath('songBookmarks.0', $song->id);
        $this->assertSame($before, $state->fresh()->livePayload());
        $this->actingAs($owner)->getJson('/studio/library')->assertJsonPath('songBookmarks', []);
        $this->actingAs($member)->putJson($url, ['bookmarked' => false])->assertOk();
        $this->assertDatabaseCount('song_bookmarks', 0);
    }

    public function test_bookmarks_cannot_access_other_workspaces_or_non_song_items(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($owner);
        $foreignSong = GraphicItem::factory()->create(['user_id' => $other->id, 'kind' => 'song']);
        $excerpt = GraphicItem::factory()->create(['user_id' => $owner->id, 'kind' => 'excerpt']);
        foreach ([$foreignSong, $excerpt] as $item) {
            $this->putJson('/studio/items/'.$item->id.'/bookmark', ['bookmarked' => true])->assertNotFound();
        }
        $song = GraphicItem::factory()->create(['user_id' => $owner->id, 'kind' => 'song']);
        $url = '/studio/items/'.$song->id.'/bookmark';
        $this->putJson($url, [])->assertUnprocessable();
        $this->putJson($url, ['bookmarked' => true])->assertOk();
        $song->delete();
        $this->assertDatabaseCount('song_bookmarks', 0);
    }
}
