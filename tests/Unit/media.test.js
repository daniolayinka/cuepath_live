import test from "node:test";
import assert from "node:assert/strict";
import { mediaPosition, shouldPlay } from "../../resources/js/lib/media.js";

test("remote players derive the same playhead from the server anchor", () => {
    const background = { position: 12, playing: true, anchor_at: 100000 };
    assert.equal(mediaPosition(background, 103500, 30), 15.5);
    assert.equal(mediaPosition(background, 99000, 30), 12);
    assert.equal(
        mediaPosition({ ...background, playing: false }, 120000, 30),
        12,
    );
});
test("ended videos stop while loops wrap to their actual position", () => {
    const background = { position: 12, playing: true, anchor_at: 100000 };
    assert.equal(mediaPosition(background, 125000, 30), 30);
    assert.equal(shouldPlay(background, 30, 30), false);
    assert.equal(mediaPosition({ ...background, loop: true }, 125000, 30), 7);
    assert.equal(shouldPlay({ ...background, loop: true }, 30, 30), true);
    assert.equal(shouldPlay({ playing: false }, 10, 30), false);
});
test("unbounded live streams use elapsed time without a finite duration", () => {
    assert.equal(mediaPosition(null), 0);
    assert.equal(
        mediaPosition(
            { position: 4, playing: true, anchor_at: 100000 },
            110000,
        ),
        14,
    );
    assert.equal(shouldPlay({ playing: true }, 200, 0), true);
});

test("slideshows advance from the shared anchor, pause, loop and stop on the final image", async () => {
    const { slideshowIndex } = await import("../../resources/js/lib/media.js");
    const background = {
        position: 0,
        playing: true,
        anchor_at: 100000,
        metadata: { interval: 5, slides: [{}, {}, {}] },
    };
    assert.equal(slideshowIndex(background, 104999), 0);
    assert.equal(slideshowIndex(background, 105000), 1);
    assert.equal(slideshowIndex(background, 130000), 2);
    assert.equal(slideshowIndex({ ...background, loop: true }, 116000), 0);
    assert.equal(
        slideshowIndex({ ...background, playing: false, position: 5 }, 130000),
        1,
    );
});

test("a still slideshow background captures one frame without changing the live timeline", async () => {
    const { stillSlideshow, slideshowIndex } =
        await import("../../resources/js/lib/media.js");
    const background = {
        kind: "slideshow",
        playback_id: "live-session",
        position: 0,
        playing: true,
        anchor_at: 100000,
        loop: true,
        metadata: { interval: 5, slides: [{}, {}, {}] },
    };
    const still = stillSlideshow(background, 106000);
    assert.equal(slideshowIndex(still, 140000), 1);
    assert.equal(slideshowIndex(background, 111000), 2);
    assert.equal(background.playing, true);
    assert.equal(background.anchor_at, 100000);
    assert.equal(still.playback_id, background.playback_id);
    const video = { kind: "video", playing: true };
    assert.equal(stillSlideshow(video), video);
});
