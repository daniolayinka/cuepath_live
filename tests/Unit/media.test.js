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
