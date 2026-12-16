import test from "node:test";
import assert from "node:assert/strict";
import { createClipAudioPolicy } from "../../resources/js/lib/clip-audio-policy.js";
function harness() {
    const state = {},
        output = { mainMuted: false },
        calls = [];
    const audio = {
        getListeningTo: () => output.listen ?? "preview",
        setProgrammeSource: (source, options) => {
            output.source = source;
            output.options = options;
            calls.push({ source, options });
        },
        setChannelMuted: (channel, muted) => {
            output[`${channel}Muted`] = muted;
        },
        listenTo: async (source) => {
            output.listen = source;
        },
    };
    return {
        state,
        output,
        policy: createClipAudioPolicy(audio, state),
        calls,
    };
}
test("Main reduces only after the committed clip confirms playback; each stop condition restores it", async () => {
    const h = harness();
    await h.policy.commitClip({ playbackId: "A", audioEnabled: true });
    assert.equal(h.output.source, "main");
    assert.equal(h.output.listen, "off");
    h.policy.observe({ playbackId: "A", status: "playing" });
    assert.equal(h.output.source, "mix");
    assert.equal(h.output.options.mainReduction, 0.25);
    for (const status of ["paused", "ended", "stopped", "unavailable"]) {
        h.policy.observe({ playbackId: "A", status });
        assert.equal(h.output.source, "main");
        h.policy.observe({ playbackId: "A", status: "playing" });
        assert.equal(h.output.source, "mix");
    }
});
test("channel mutes are independent and restoring Main cannot unmute an explicit Main mute", async () => {
    const h = harness();
    await h.policy.commitClip({ playbackId: "A", audioEnabled: true });
    h.policy.observe({ playbackId: "A", status: "playing" });
    h.policy.setMainMuted(true);
    h.policy.setClipMuted(true);
    assert.equal(h.output.source, "main");
    assert.equal(h.output.mainMuted, true);
    h.policy.setClipMuted(false);
    assert.equal(h.output.source, "mix");
    h.policy.restoreMain();
    assert.equal(h.output.options.mainReduction, 1);
    assert.equal(h.output.options.restoreMain, true);
    assert.equal(h.output.mainMuted, true);
    h.policy.observe({ playbackId: "A", status: "ended" });
    assert.equal(h.output.mainMuted, true);
});
test("late player events cannot change the new Live clip or resurrect a cleared clip", async () => {
    const h = harness();
    await h.policy.commitClip({ playbackId: "A", audioEnabled: true });
    await h.policy.commitClip({ playbackId: "B", audioEnabled: false });
    assert.equal(
        h.policy.observe({ playbackId: "A", status: "playing" }),
        false,
    );
    h.policy.observe({ playbackId: "B", status: "playing" });
    assert.equal(h.output.source, "main");
    h.policy.clearClip();
    assert.equal(
        h.policy.observe({ playbackId: "B", status: "playing" }),
        false,
    );
    assert.equal(h.output.source, "main");
});

test("a clip take clears Preview listening but preserves an explicit Programme listening choice", async () => {
    const h = harness();
    h.output.listen = "programme";
    await h.policy.commitClip({ playbackId: "A", audioEnabled: true });
    assert.equal(h.output.listen, "programme");
});
