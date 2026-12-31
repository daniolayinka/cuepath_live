import test from "node:test";
import assert from "node:assert/strict";
import { createLiveInputCapture, pairedCameraAudio } from "../../resources/js/lib/live-input-capture.js";

function picture() {
    const track = Object.assign(new EventTarget(), {
        readyState: "live",
        stop() {
            this.readyState = "ended";
        },
    });
    return {
        getTracks: () => [track],
        getVideoTracks: () => [track],
        getAudioTracks: () => [],
    };
}
function harness(acquire = async () => picture()) {
    const constraints = [],
        updates = [];
    const env = {
        crypto,
        navigator: {
            mediaDevices: {
                getUserMedia: async (value) => {
                    constraints.push(value);
                    return acquire(value);
                },
            },
        },
    };
    const inputs = createLiveInputCapture({
        limit: 2,
        env,
        changed: (value) => updates.push(value),
    });
    return { inputs, constraints, updates };
}
test("preparing B leaves live A and its tracks intact; inactive B can be removed", async () => {
    const h = harness();
    const a = await h.inputs.prepareDevice("A", "card-A");
    assert.equal(h.inputs.getLive(), null);
    h.inputs.commitLive(a.id, a.generation);
    const b = await h.inputs.prepareDevice("B", "card-B");
    h.inputs.remove("B");
    assert.equal(h.inputs.getLive().id, "A");
    assert.equal(a.stream.getVideoTracks()[0].readyState, "live");
    assert.equal(b.stream.getVideoTracks()[0].readyState, "ended");
    assert.ok(h.constraints.every((value) => value.audio === false));
    assert.equal(h.constraints[0].video.deviceId.exact, "card-A");
    assert.throws(() => h.inputs.remove("A"), /Currently Live/);
    h.inputs.clearLive();
    h.inputs.remove("A");
    assert.equal(a.stream.getVideoTracks()[0].readyState, "ended");
    h.inputs.dispose();
});
test("input recovery needs an explicit new generation take and rejects stale readiness", async () => {
    const h = harness();
    const a = await h.inputs.prepareDevice("A", "card");
    h.inputs.commitLive(a.id, a.generation);
    a.stream.getVideoTracks()[0].dispatchEvent(new Event("ended"));
    assert.equal(h.inputs.getLive(), null);
    const recovered = await h.inputs.prepareDevice("A", "card");
    assert.equal(
        h.inputs.getLive(),
        null,
        "reconnecting never republishes a picture",
    );
    assert.throws(() => h.inputs.commitLive("A", a.generation), /changed/);
    h.inputs.commitLive("A", recovered.generation);
    assert.equal(h.inputs.getLive().id, "A");
    h.inputs.dispose();
});
test("a removed input cannot return when its permission request finishes late", async () => {
    let grant;
    const h = harness(
        () =>
            new Promise((resolve) => {
                grant = resolve;
            }),
    );
    const pending = h.inputs.prepareDevice("A", "card");
    h.inputs.remove("A");
    const late = picture();
    grant(late);
    assert.equal(await pending, null);
    assert.equal(late.getVideoTracks()[0].readyState, "ended");
    assert.equal(h.inputs.getLive(), null);
    h.inputs.dispose();
});
test("capacity is supplied explicitly; no default camera/microphone fallback", async () => {
    const h = harness();
    await assert.rejects(h.inputs.prepareDevice("A", "default"), /specific/);
    await h.inputs.prepareDevice("A", "card-A");
    await h.inputs.prepareDevice("B", "card-B");
    await assert.rejects(h.inputs.prepareDevice("C", "card-C"), /limit/);
    assert.equal(h.constraints.length, 2);
    h.inputs.dispose();
});

test("an obsolete on-air generation cannot permanently block removal of a reconnected inactive source", async () => {
    const h = harness();
    const first = await h.inputs.prepareDevice("A", "card");
    h.inputs.commitLive("A", first.generation);
    first.stream.getVideoTracks()[0].dispatchEvent(new Event("ended"));
    const replacement = await h.inputs.prepareDevice("A", "card");
    assert.equal(h.inputs.getLive(), null);
    h.inputs.remove("A");
    assert.equal(replacement.stream.getVideoTracks()[0].readyState, "ended");
    h.inputs.dispose();
});

test("camera capture rejects unexpected audio tracks when no audio device was selected", async () => {
    const stream = picture();
    const audio = new EventTarget();
    audio.kind = "audio";
    audio.readyState = "live";
    audio.stop = () => (audio.readyState = "ended");
    const video = stream.getVideoTracks()[0];
    stream.getTracks = () => [video, audio];
    stream.getAudioTracks = () => [audio];
    const h = harness(async () => stream);
    await assert.rejects(
        h.inputs.prepareDevice("A", "card"),
        /camera or capture card is unavailable/,
    );
    assert.equal(h.constraints[0].audio, false);
    h.inputs.dispose();
    assert.equal(audio.readyState, "ended");
});

test("captures the selected audio device alongside video and releases both together", async () => {
    const stream = picture();
    const audio = picture().getVideoTracks()[0];
    stream.getAudioTracks = () => [audio];
    stream.getTracks = () => [...stream.getVideoTracks(), audio];
    const h = harness(async () => stream);
    const camera = await h.inputs.prepareDevice("A", "card", "hdmi-audio");
    assert.equal(h.constraints[0].audio.deviceId.exact, "hdmi-audio");
    assert.equal(camera.stream.getAudioTracks()[0], audio);
    h.inputs.dispose();
    assert.equal(audio.readyState, "ended");
});

test("only one named audio input in the same hardware group can supply camera audio", () => {
    const camera = { kind: "videoinput", deviceId: "card", groupId: "hdmi" };
    const embedded = { kind: "audioinput", deviceId: "card-audio", groupId: "hdmi" };
    const devices = [camera, { ...embedded, deviceId: "default" }, { ...embedded, deviceId: "main", groupId: "mixer" }];
    assert.equal(pairedCameraAudio(devices, "card"), "");
    assert.equal(pairedCameraAudio([...devices, embedded], "card"), "card-audio");
    assert.equal(pairedCameraAudio([...devices, embedded, { ...embedded, deviceId: "other" }], "card"), "");
});

test("an unavailable paired audio device leaves the camera usable as video only", async () => {
    const h = harness(async constraints => {
        if (constraints.audio) throw new Error("Audio unavailable");
        return picture();
    });
    const camera = await h.inputs.prepareDevice("A", "card", "hdmi");
    assert.equal(camera.stream.getAudioTracks().length, 0);
    assert.equal(h.constraints[1].video.deviceId.exact, "card");
    assert.equal(h.constraints[1].audio, false);
    h.inputs.dispose();
});
