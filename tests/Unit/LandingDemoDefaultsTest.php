<?php

namespace Tests\Unit;

use App\LandingContent;
use PHPUnit\Framework\TestCase;

class LandingDemoDefaultsTest extends TestCase
{
    public function test_only_exact_previous_defaults_follow_the_new_demo_images_and_captions(): void
    {
        $content = $this->getMockBuilder(LandingContent::class)->onlyMethods(['sections'])->getMock();
        $content->method('sections')->willReturn([[
            'copy' => [
                ['key' => 'demo_caption_1', 'default' => 'Choose a translation and preview a verse.'],
                ['key' => 'demo_caption_2', 'default' => 'Choose a verse or chorus.'],
            ],
            'images' => [
                ['key' => 'demo_screen_1', 'alt' => 'Bible search'],
                ['key' => 'demo_screen_2', 'alt' => 'Lyrics preview'],
                ['key' => 'demo_screen_3', 'alt' => 'Graphics preview'],
            ],
        ]]);
        $original = ['slug' => 'home',
            'landing_copy' => ['demo_caption_1' => 'Find a passage in your chosen translation. Keep the current verse on screen while you preview the next one.', 'demo_caption_2' => 'Our choir rehearsal'],
            'landing_images' => [
                'demo_screen_1' => ['asset_id' => null, 'alt' => 'James 3:3 in the left half of Preview over a service photograph, with James 3:1 still Live'],
                'demo_screen_2' => ['asset_id' => 'uploaded-photo', 'alt' => 'Song lyrics in the lower quarter over a photograph of a woman singing.'],
                'demo_screen_3' => ['asset_id' => null, 'alt' => 'A custom description'],
            ],
        ];
        $result = $content->defaults($original);
        $this->assertSame('Choose a translation and preview a verse.', $result['landing_copy']['demo_caption_1']);
        $this->assertSame('Our choir rehearsal', $result['landing_copy']['demo_caption_2']);
        $this->assertSame(['asset_id' => null, 'alt' => 'Bible search'], $result['landing_images']['demo_screen_1']);
        $this->assertSame($original['landing_images']['demo_screen_2'], $result['landing_images']['demo_screen_2']);
        $this->assertSame($original['landing_images']['demo_screen_3'], $result['landing_images']['demo_screen_3']);
        $this->assertSame($result, $content->defaults($result));
    }
}
