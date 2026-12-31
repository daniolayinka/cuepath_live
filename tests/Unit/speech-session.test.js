import { test } from "node:test";
import assert from "node:assert/strict";
import { createSpeechSession } from "../../resources/js/lib/speech-session.js";
import { createOutbox } from "../../resources/js/lib/transcript-outbox.js";

function harness(overrides = {}, input = null) {
    const instances = [],
        entries = [],
        tracks = [];
    class Recognition {
        static async available() {
            return "available";
        }
        static async install() {
            return true;
        }
        constructor() {
            instances.push(this);
        }
        start(track) {
            this.track = track;
            assert.equal(this.processLocally, true);
            this.onstart();
        }
        stop() {
            this.onend?.();
        }
        abort() {
            this.onend?.();
        }
    }
    Recognition.prototype.processLocally = false;
    const env = {
        SpeechRecognition: Recognition,
        crypto,
        isSecureContext: true,
        navigator: {
            mediaDevices: {
                enumerateDevices: async () => [],
                getUserMedia: async () => {
                    const track = {
                        label: "Selected mixer",
                        readyState: "live",
                        stop() {
                            this.readyState = "ended";
                        },
                    };
                    tracks.push(track);
                    return {
                        getTracks: () => [track],
                        getAudioTracks: () => [track],
                    };
                },
            },
        },
        ...overrides,
    };
    const state = {
        model: "available",
        status: "idle",
        language: "en-US",
        deviceId: "mixer",
        interim: "",
    };
    const engine = createSpeechSession(
        state,
        (e) => entries.push(e),
        env,
        () => {},
        input,
    );
    return { engine, state, instances, entries, tracks, env };
}
const result = (text) => {
    const r = [{ transcript: text }];
    r.isFinal = true;
    return r;
};
test("deduplicates final callbacks, preserves a session across pause, restarts after natural end", async () => {
    const h = harness();
    await h.engine.start("group");
    h.instances[0].onresult({ results: [result("First words.")] });
    h.instances[0].onresult({ results: [result("First words.")] });
    assert.equal(h.entries.length, 1);
    h.engine.pause();
    assert.equal(h.state.status, "paused");
    assert.equal(h.tracks[0].readyState, "ended");
    await h.engine.start("group");
    h.instances[1].onresult({ results: [result("Next words.")] });
    assert.equal(h.entries[0].session_id, h.entries[1].session_id);
    assert.equal(h.entries[1].sequence, 1);
    h.instances[1].onend();
    await new Promise((r) => setTimeout(r, 550));
    assert.equal(h.instances.length, 3);
    h.engine.stop();
    assert.equal(h.state.status, "idle");
    h.engine.dispose();
});

test("stopping borrowed recognition releases only its lease, not the owner's Programme track", async () => {
    const main = {
        readyState: "live",
        label: "Shared sound card",
        stop() {
            this.readyState = "ended";
        },
    };
    const borrowed = { ...main };
    let released = 0;
    const h = harness(
        {},
        {
            acquire: async () => ({
                stream: {
                    getAudioTracks: () => [borrowed],
                    getTracks: () => [borrowed],
                },
                release: () => {
                    released++;
                    borrowed.stop();
                },
            }),
        },
    );
    h.env.navigator.mediaDevices.getUserMedia = () => {
        throw new Error("Must not capture twice");
    };
    await h.engine.start("group");
    assert.equal(h.instances[0].track, borrowed);
    h.engine.stop();
    assert.equal(released, 1);
    assert.equal(main.readyState, "live");
    assert.equal(borrowed.readyState, "ended");
    h.engine.dispose();
    assert.equal(released, 1);
});

test("fatal recognition failure cannot stop the shared owner track", async () => {
    const track = {
        readyState: "live",
        label: "Programme",
        stop() {
            throw new Error("Recognition does not own this track");
        },
    };
    let released = 0;
    const h = harness(
        {},
        {
            acquire: async () => ({
                stream: { getAudioTracks: () => [track] },
                release: () => released++,
            }),
        },
    );
    await h.engine.start("group");
    h.instances[0].onerror({ error: "not-allowed" });
    assert.equal(h.state.status, "error");
    assert.equal(released, 1);
    assert.equal(track.readyState, "live");
    h.engine.dispose();
});

test("Main ownership loss aborts borrowed recognition without a new capture or fallback", async () => {
    const controller = new AbortController();
    const track = new EventTarget();
    Object.assign(track, { readyState: "live", label: "Main" });
    let released = 0;
    const h = harness(
        {},
        {
            acquire: async () => ({
                stream: { getAudioTracks: () => [track] },
                signal: controller.signal,
                release: () => released++,
            }),
        },
    );
    await h.engine.start("group");
    controller.abort();
    assert.equal(h.state.status, "error");
    assert.match(h.state.error, /disconnected/);
    assert.equal(released, 1);
    assert.equal(h.tracks.length, 0);
    h.engine.dispose();
});
test("stop during microphone permission discards a late stream and never begins recognition", async () => {
    const h = harness();
    let grant;
    const track = {
        stop() {
            this.stopped = true;
        },
    };
    h.env.navigator.mediaDevices.getUserMedia = () =>
        new Promise((resolve) => (grant = resolve));
    const opening = h.engine.start("group");
    h.engine.stop();
    grant({ getTracks: () => [track] });
    await opening;
    assert.equal(track.stopped, true);
    assert.equal(h.instances.length, 0);
    assert.equal(h.state.status, "idle");
    h.engine.dispose();
});
test("interim revisions and short pauses never replace confirmed words", async () => {
    const h = harness();
    await h.engine.start("group");
    const recognition = h.instances[0];
    const first = result("Keep these confirmed words.");
    const provisional = result("The wrong draft");
    provisional.isFinal = false;
    recognition.onresult({ results: [first, provisional] });
    provisional[0].transcript = "The revised draft";
    recognition.onresult({ resultIndex: 1, results: [first, provisional] });
    recognition.onresult({ resultIndex: 1, results: [first] });
    assert.equal(h.state.interim, "");
    assert.deepEqual(
        h.entries.map((e) => e.body),
        [first[0].transcript],
    );
    recognition.onresult({
        resultIndex: 1,
        results: [first, result("Append the next confirmed phrase.")],
    });
    assert.deepEqual(
        h.entries.map((e) => e.body),
        ["Keep these confirmed words.", "Append the next confirmed phrase."],
    );
    h.engine.dispose();
});

test("late callbacks from an ended recognizer cannot alter the restarted session", async () => {
    const h = harness();
    await h.engine.start("group");
    const previous = h.instances[0];
    previous.onresult({ results: [result("Before the pause.")] });
    previous.onend();
    await new Promise((resolve) => setTimeout(resolve, 550));
    h.instances[1].onresult({ results: [result("After the pause.")] });
    previous.onresult({ results: [result("Late stale words.")] });
    previous.onerror({ error: "audio-capture" });
    previous.onend();
    assert.equal(h.state.status, "listening");
    assert.deepEqual(
        h.entries.map((e) => e.body),
        ["Before the pause.", "After the pause."],
    );
    assert.equal(h.entries[0].session_id, h.entries[1].session_id);
    h.engine.dispose();
});
test("denied permission never falls back to cloud recognition", async () => {
    const h = harness();
    h.env.navigator.mediaDevices.getUserMedia = async () => {
        throw new DOMException("Denied", "NotAllowedError");
    };
    await h.engine.start("group");
    assert.equal(h.state.status, "error");
    assert.match(h.state.error, /denied/);
    assert.equal(h.instances.length, 0);
    h.engine.dispose();
});
test("disconnected input stops and reports an actionable error", async () => {
    const h = harness();
    await h.engine.start("group");
    h.tracks[0].onended();
    assert.equal(h.state.status, "error");
    assert.match(h.state.error, /disconnected/);
    assert.equal(h.tracks[0].readyState, "ended");
    h.engine.dispose();
});
test("outbox survives a failed request and reload, then clears only acknowledged text", async () => {
    const values = new Map();
    const storage = {
        getItem: (k) => values.get(k),
        setItem: (k, v) => values.set(k, v),
        removeItem: (k) => values.delete(k),
    };
    const changes = [];
    const first = createOutbox({
        userId: 1,
        storage,
        changed: (c) => changes.push(c),
        saved: () => {},
        send: async () => {
            throw new Error("Offline");
        },
    });
    first.add({ id: "one", groupId: "group", body: "Keep me" });
    await new Promise((r) => setTimeout(r, 0));
    assert.equal(first.entries().length, 1);
    let saved = 0;
    const second = createOutbox({
        userId: 1,
        storage,
        changed: () => {},
        saved: (batch) => (saved += batch.length),
        send: async () => ({ saved: ["one"] }),
    });
    await second.flush();
    assert.equal(saved, 1);
    assert.equal(second.entries().length, 0);
    assert.equal(values.size, 0);
});
test("storage denial is visible while in-memory recovery and saves still work", async () => {
    let durable;
    const box = createOutbox({
        userId: 2,
        storage: {
            getItem() {
                throw Error();
            },
            setItem() {
                throw Error();
            },
            removeItem() {
                throw Error();
            },
        },
        changed: (c) => {
            if ("durable" in c) durable = c.durable;
        },
        saved: () => {},
        send: async () => {
            throw Error("Offline");
        },
    });
    box.add({ id: "two", groupId: "group", body: "Pending" });
    await new Promise((r) => setTimeout(r, 0));
    assert.equal(durable, false);
    assert.equal(box.entries().length, 1);
});

test("uses the exact chosen input and cannot start if the local model is missing", async () => {
    const h = harness();
    let constraints;
    const acquire = h.env.navigator.mediaDevices.getUserMedia;
    h.env.navigator.mediaDevices.getUserMedia = (options) => {
        constraints = options;
        return acquire();
    };
    await h.engine.start("group");
    assert.equal(constraints.audio.deviceId.exact, "mixer");
    assert.equal(constraints.audio.noiseSuppression.ideal, true);
    h.engine.stop();
    h.state.model = "downloadable";
    await h.engine.start("group");
    assert.equal(h.instances.length, 1);
    assert.match(h.state.error, /language pack/);
    h.engine.dispose();
});
test("fatal recognition errors release the microphone and ignore late callbacks", async () => {
    const h = harness();
    await h.engine.start("group");
    h.instances[0].onerror({ error: "not-allowed" });
    h.instances[0].onresult({ results: [result("Late words")] });
    assert.equal(h.state.status, "error");
    assert.equal(h.tracks[0].readyState, "ended");
    assert.equal(h.entries.length, 0);
    h.engine.dispose();
});

test("supported vocabulary hints and automatic punctuation are applied locally", async () => {
    const h = harness();
    h.env.SpeechRecognition.prototype.phrases = [];
    h.env.SpeechRecognition.prototype.unspokenPunctuation = false;
    h.env.SpeechRecognitionPhrase = class {
        constructor(phrase, boost) {
            this.phrase = phrase;
            this.boost = boost;
        }
    };
    h.state.hints = "CuePath\nBrendy Mba";
    h.state.processing = "mixer";
    await h.engine.start("group");
    assert.equal(h.instances[0].phrases.length, 2);
    assert.equal(h.instances[0].phrases[0].boost, 3);
    assert.equal(h.instances[0].unspokenPunctuation, true);
    assert.equal(h.instances[0].processLocally, true);
    h.engine.dispose();
});
test("dictation availability falls back only to another local language pack", async () => {
    const h = harness();
    const calls = [];
    h.env.SpeechRecognition.available = async (options) => {
        calls.push(options);
        return options.quality ? "unavailable" : "available";
    };
    await h.engine.check();
    assert.equal(h.state.model, "available");
    assert.equal(h.state.dictationPreferred, false);
    assert.equal(calls.length, 2);
    assert.ok(calls.every((c) => c.processLocally));
    h.engine.dispose();
});

test("rejected vocabulary hints restart local recognition without hints", async () => {
    const h = harness();
    h.env.SpeechRecognition.prototype.phrases = [];
    h.env.SpeechRecognitionPhrase = class {
        constructor(phrase) {
            this.phrase = phrase;
        }
    };
    h.state.hints = "CuePath";
    await h.engine.start("group");
    h.instances[0].onerror({ error: "phrases-not-supported" });
    await new Promise((resolve) => setTimeout(resolve, 550));
    assert.equal(h.instances.length, 2);
    assert.equal(h.state.hintsApplied, false);
    assert.equal(h.instances[1].processLocally, true);
    h.engine.dispose();
});

test("audio discovery lists specific inputs after permission and releases the probe even if listing fails", async () => {
    const h = harness();
    const media = h.env.navigator.mediaDevices;
    const originalCapture = media.getUserMedia;
    media.getUserMedia = async (options) => {
        assert.deepEqual(options, { audio: true, video: false });
        return originalCapture();
    };
    media.enumerateDevices = async () => [
        { kind: "audioinput", deviceId: "" },
        { kind: "audioinput", deviceId: "default" },
        { kind: "audiooutput", deviceId: "speaker" },
        { kind: "audioinput", deviceId: "usb" },
    ];
    await h.engine.allowDevices();
    assert.deepEqual(h.state.devices.map((item) => item.deviceId), ["usb"]);
    media.enumerateDevices = async () => { throw Error("Device disconnected"); };
    await assert.rejects(h.engine.allowDevices(), /disconnected/);
    assert.ok(h.tracks.every((track) => track.readyState === "ended"));
    assert.equal(h.instances.length, 0);
});

test("an acquired track starts recognition even if device enumeration is unavailable", async () => {
    const h = harness();
    h.env.navigator.mediaDevices.enumerateDevices = async () => { throw Error("Unavailable"); };
    await h.engine.start("fixture");
    assert.equal(h.instances[0].track, h.tracks[0]);
    h.engine.dispose();
});
