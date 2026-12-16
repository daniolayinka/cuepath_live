import test from "node:test";
import assert from "node:assert/strict";
import {
    vdoReceiverUrl,
    createVdoReceiver,
} from "../../resources/js/lib/vdo-receiver.js";

test("only an allowlisted, single VDO receiver is loaded and live-picture audio is excluded", () => {
    const result = new URL(
        vdoReceiverUrl(
            "https://vdo.ninja/?view=sample123&password=example&website=https://bad.example&pushloudness",
        ),
    );
    assert.equal(result.origin, "https://vdo.ninja");
    assert.equal(result.searchParams.get("view"), "sample123");
    assert.ok(result.searchParams.has("noaudio"));
    assert.ok(!result.searchParams.has("website"));
    assert.ok(!result.searchParams.has("pushloudness"));
    for (const input of [
        "https://bad.example/?view=sample",
        "https://vdo.ninja.bad.example/?view=sample",
        "https://vdo.ninja/?push=sample",
        "https://vdo.ninja/?view=a,b",
        "https://vdo.ninja/?view=a&view=b",
        "https://vdo.ninja/?view=a&scene",
        "javascript:alert(1)",
    ])
        assert.throws(() => vdoReceiverUrl(input));
});
test("absent sender stays Waiting; readiness needs correctly scoped decoded-picture evidence", () => {
    const sent = [],
        handlers = {},
        statuses = [];
    const frame = {
        contentWindow: {
            postMessage: (data, origin) => sent.push({ data, origin }),
        },
        addEventListener() {},
        removeEventListener() {},
        removeAttribute() {},
    };
    const env = {
        crypto,
        addEventListener: (name, callback) => {
            handlers[name] = callback;
        },
        removeEventListener() {},
        setInterval: () => 1,
        clearInterval() {},
    };
    const receiver = createVdoReceiver(
        frame,
        "https://vdo.ninja/?view=sample",
        { env, changed: (state) => statuses.push(state.status) },
    );
    receiver.request();
    const cib = sent[0].data.cib;
    assert.equal(receiver.getStatus(), "waiting");
    const valid = {
        origin: "https://vdo.ninja",
        source: frame.contentWindow,
        data: { cib, stats: { inbound: [{ framesDecoded: 42 }] } },
    };
    handlers.message({ ...valid, origin: "https://bad.example" });
    handlers.message({ ...valid, source: {} });
    handlers.message({
        ...valid,
        data: { cib: "unrelated", stats: valid.data.stats },
    });
    assert.equal(receiver.getStatus(), "waiting");
    handlers.message(valid);
    assert.equal(receiver.getStatus(), "ready");
    handlers.message({
        ...valid,
        data: {
            cib,
            stats: {
                outbound_stats: [
                    { _decodeFrames: 43, _frameWidth: 640, _frameHeight: 360 },
                ],
            },
        },
    });
    assert.equal(receiver.getDiagnostics().decodedFrames, 43);
    assert.equal(frame.allow, "autoplay");
    assert.equal(frame.referrerPolicy, "no-referrer");
    assert.ok(sent.every((message) => message.origin === "https://vdo.ninja"));
    receiver.dispose();
    assert.equal(receiver.getStatus(), "disconnected");
});
