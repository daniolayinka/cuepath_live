import test from "node:test";
import assert from "node:assert/strict";
import {
    tickerOffset,
    tickerX,
    tickerFinished,
    tickerHeight,
    tickerText,
} from "../../resources/js/lib/ticker.js";
const ticker = {
    text_width: 500,
    offset: 0,
    playing: true,
    anchor_at: 100000,
    messages: [{ body: "  Welcome\n everyone " }, { body: "Sunday service" }],
    config: { speed: 80, direction: "left", loop: true, font_size: 40 },
};
test("ticker motion uses the shared anchor and preserves pause position", () => {
    assert.equal(tickerOffset(ticker, 105000), 400);
    assert.equal(tickerX(ticker, 105000), 1520);
    assert.equal(
        tickerX(
            { ...ticker, config: { ...ticker.config, direction: "right" } },
            105000,
        ),
        -100,
    );
    assert.equal(
        tickerOffset({ ...ticker, playing: false, offset: 400 }, 150000),
        400,
    );
    assert.equal(tickerOffset(ticker, 99000), 0);
});
test("looping and a single pass use the same measured travel distance", () => {
    assert.equal(tickerOffset(ticker, 132450), 80);
    const once = { ...ticker, config: { ...ticker.config, loop: false } };
    assert.equal(tickerFinished(once, 150000), true);
    assert.equal(tickerOffset(once, 150000), 2516);
    assert.equal(tickerFinished(ticker, 150000), false);
});
test("messages preserve order and reserve sufficient band height", () => {
    assert.equal(tickerText(ticker), "Welcome everyone   •   Sunday service");
    assert.equal(tickerHeight(ticker), 80);
    assert.equal(tickerHeight({ config: { font_size: 80 } }), 136);
});
