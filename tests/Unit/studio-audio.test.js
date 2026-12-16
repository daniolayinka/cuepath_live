import test from "node:test";
import assert from "node:assert/strict";
import { createStudioAudio } from "../../resources/js/lib/studio-audio.js";

class Track extends EventTarget {
    constructor(label = "Sound card") {
        super();
        this.label = label;
        this.readyState = "live";
    }
    stop() {
        this.readyState = "ended";
    }
    clone() {
        return new Track(this.label);
    }
}
class Stream {
    constructor(tracks = [new Track()]) {
        this.tracks = tracks;
    }
    getTracks() {
        return this.tracks;
    }
    getAudioTracks() {
        return this.tracks;
    }
}
class Node {
    constructor() {
        this.gain = { value: 1 };
        this.connections = new Set();
        this.fftSize = 512;
    }
    connect(node) {
        this.connections.add(node);
        return node;
    }
    disconnect() {
        this.connections.clear();
    }
    getFloatTimeDomainData(data) {
        data.fill(0);
    }
}
class Context {
    destination = new Node();
    state = "running";
    createGain() {
        return new Node();
    }
    createAnalyser() {
        return new Node();
    }
    createMediaStreamDestination() {
        return Object.assign(new Node(), { stream: new Stream() });
    }
    createMediaStreamSource() {
        return new Node();
    }
    async resume() {}
    async close() {
        this.state = "closed";
    }
}
function harness(acquire = async () => new Stream()) {
    const requests = [],
        streams = [],
        state = {};
    const env = {
        AudioContext: Context,
        MediaStream: Stream,
        AbortController,
        setInterval: () => 1,
        clearInterval: () => {},
        navigator: {
            mediaDevices: {
                getUserMedia: async (constraints) => {
                    requests.push(constraints);
                    const stream = await acquire(constraints);
                    streams.push(stream);
                    return stream;
                },
            },
        },
    };
    return { audio: createStudioAudio(state, env), state, requests, streams };
}
test("explicit Main device is captured once and borrowed recognition releases only its clone", async () => {
    const h = harness();
    await h.audio.selectMain("sound-card");
    await h.audio.selectMain("sound-card");
    const first = h.audio.borrowMain();
    const second = h.audio.borrowMain();
    first.release();
    assert.equal(h.requests.length, 1);
    assert.equal(h.requests[0].audio.deviceId.exact, "sound-card");
    assert.equal(h.requests[0].audio.echoCancellation.ideal, false);
    assert.equal(first.stream.getAudioTracks()[0].readyState, "ended");
    assert.equal(second.stream.getAudioTracks()[0].readyState, "live");
    assert.equal(h.streams[0].getAudioTracks()[0].readyState, "live");
    h.audio.stopMain();
    assert.equal(second.signal.aborted, true);
    assert.equal(second.stream.getAudioTracks()[0].readyState, "ended");
    await h.audio.dispose();
});
test("device loss is visible and never captures a fallback", async () => {
    const h = harness();
    await h.audio.selectMain("usb");
    h.audio.setProgrammeSource("main");
    const borrowed = h.audio.borrowMain();
    h.streams[0].getAudioTracks()[0].dispatchEvent(new Event("ended"));
    assert.equal(h.state.mainStatus, "unavailable");
    assert.equal(h.state.programmeSource, "main");
    assert.equal(h.state.programmeStatus, "unavailable");
    assert.equal(h.requests.length, 1);
    assert.equal(borrowed.signal.aborted, true);
    await assert.rejects(h.audio.selectMain("default"), /specific/);
    assert.equal(h.requests.length, 1);
    await h.audio.dispose();
});
test("late capture cannot replace the newer selected Main device", async () => {
    let finishFirst;
    const h = harness(({ audio }) =>
        audio.deviceId.exact === "first"
            ? new Promise((resolve) => {
                  finishFirst = resolve;
              })
            : new Stream([new Track("Second")]),
    );
    const first = h.audio.selectMain("first");
    while (!finishFirst) await new Promise((resolve) => setImmediate(resolve));
    await h.audio.selectMain("second");
    const stale = new Stream();
    finishFirst(stale);
    await first;
    assert.equal(stale.getAudioTracks()[0].readyState, "ended");
    assert.equal(h.state.mainDeviceId, "second");
    assert.equal(h.state.mainLabel, "Second");
    await h.audio.dispose();
});
test("Programme mute, Listen and recognition ownership are independent", async () => {
    const h = harness();
    await h.audio.selectMain("usb");
    const borrowed = h.audio.borrowMain();
    h.audio.setProgrammeSource("main");
    const programme = h.audio.getProgrammeStream();
    h.audio.setProgrammeMuted(true);
    await h.audio.listenTo("preview");
    assert.equal(h.state.programmeStatus, "muted");
    assert.equal(borrowed.stream.getAudioTracks()[0].readyState, "live");
    h.audio.setProgrammeMuted(false);
    await h.audio.listenTo("off");
    assert.equal(h.state.programmeStatus, "active");
    assert.equal(h.audio.getProgrammeStream(), programme);
    assert.equal(h.requests.length, 1);
    assert.throws(() => h.audio.setProgrammeSource("media"), /Choose Main/);
    assert.throws(() => h.audio.setProgrammeGain(NaN), /level/);
    await h.audio.dispose();
});

test("clip routing requires explicit Main reduction and keeps independent live channel mutes", async () => {
    const h = harness();
    await h.audio.selectMain("usb");
    h.audio.setProgrammeSource("main");
    const clip = new Stream();
    await h.audio.setClipStream(clip);
    assert.equal(
        h.state.programmeSource,
        "main",
        "preparing clip audio never takes it Live",
    );
    assert.throws(() => h.audio.setProgrammeSource("mix"), /level/);
    assert.throws(
        () => h.audio.setProgrammeSource("mix", { mainReduction: 1 }),
        /Reduce Main/,
    );
    h.audio.setProgrammeSource("mix", { mainReduction: 0.25 });
    h.audio.setChannelMuted("main", true);
    assert.equal(h.state.clipMuted, false);
    assert.equal(h.state.mainMuted, true);
    assert.equal(h.state.programmeStatus, "active");
    h.audio.setChannelMuted("clip", true);
    assert.equal(h.state.programmeStatus, "muted");
    h.audio.setChannelMuted("main", false);
    assert.equal(h.state.programmeStatus, "active");
    assert.equal(h.state.clipMuted, true);
    const lease = h.audio.borrowMain();
    assert.equal(lease.stream.getAudioTracks()[0].readyState, "live");
    assert.equal(h.requests.length, 1);
    await h.audio.dispose();
    assert.equal(
        clip.getAudioTracks()[0].readyState,
        "live",
        "the mixer does not own the clip player's track",
    );
});
test("stopping during a pending permission request disposes its late stream", async () => {
    let finish;
    const h = harness(
        () =>
            new Promise((resolve) => {
                finish = resolve;
            }),
    );
    const opening = h.audio.selectMain("usb");
    while (!finish) await new Promise((resolve) => setImmediate(resolve));
    h.audio.stopMain();
    const late = new Stream();
    finish(late);
    await opening;
    assert.equal(h.state.mainStatus, "idle");
    assert.equal(late.getAudioTracks()[0].readyState, "ended");
    await h.audio.dispose();
});

test("clip failure does not stop Main capture or choose an unapproved fallback transition", async () => {
    const h = harness();
    await h.audio.selectMain("usb");
    const clip = new Stream();
    await h.audio.setClipStream(clip);
    h.audio.setProgrammeSource("mix", { mainReduction: 0.25 });
    clip.getAudioTracks()[0].dispatchEvent(new Event("ended"));
    assert.equal(h.state.clipStatus, "unavailable");
    assert.equal(h.state.mainStatus, "ready");
    assert.equal(h.state.programmeSource, "mix");
    assert.equal(h.state.mainReduction, 0.25);
    assert.equal(h.streams[0].getAudioTracks()[0].readyState, "live");
    await h.audio.dispose();
});
