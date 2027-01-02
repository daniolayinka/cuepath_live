// Isolated, bounded proof. Default: local generated audio only.
// Opt into the existing configured provider: node --use-system-ca --env-file=.env tests/Proof/live-inputs/run.mjs --livekit
import assert from "node:assert/strict";
import http from "node:http";
import { readFile, mkdtemp, writeFile, rm } from "node:fs/promises";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { randomUUID } from "node:crypto";
import { chromium } from "playwright-core";
import {
    AccessToken,
    RoomServiceClient,
    TrackSource,
} from "livekit-server-sdk";

const useProvider = process.argv.includes("--livekit");
const useVdo = process.argv.includes("--vdo");
const report = {
    generatedMedia: true,
    secondPhysicalSystem: false,
    provider: useProvider ? "LiveKit (existing configuration)" : "none",
    checks: {},
};
const working = await mkdtemp(join(tmpdir(), "cuepath-live-inputs-proof-"));
let browser, server, provider, roomName, proofPublisher;
let stage = "initialise local proof";
const deadline = setTimeout(() => {
    console.error("Proof exceeded its 90-second limit.");
    browser?.close().catch(() => {});
}, 90000);

function tone(frequency = 440, seconds = 30) {
    const samples = 48000 * seconds;
    const wav = Buffer.alloc(44 + samples * 2);
    wav.write("RIFF", 0);
    wav.writeUInt32LE(wav.length - 8, 4);
    wav.write("WAVEfmt ", 8);
    wav.writeUInt32LE(16, 16);
    wav.writeUInt16LE(1, 20);
    wav.writeUInt16LE(1, 22);
    wav.writeUInt32LE(48000, 24);
    wav.writeUInt32LE(96000, 28);
    wav.writeUInt16LE(2, 32);
    wav.writeUInt16LE(16, 34);
    wav.write("data", 36);
    wav.writeUInt32LE(samples * 2, 40);
    for (let sample = 0; sample < samples; sample++)
        wav.writeInt16LE(
            Math.round(
                0.25 *
                    32767 *
                    Math.sin((2 * Math.PI * frequency * sample) / 48000),
            ),
            44 + sample * 2,
        );
    return wav;
}
async function token(identity, publish) {
    const jwt = new AccessToken(
        process.env.LIVEKIT_API_KEY,
        process.env.LIVEKIT_API_SECRET,
        { identity, ttl: 90 },
    );
    jwt.addGrant({
        roomJoin: true,
        room: roomName,
        canPublish: publish,
        canSubscribe: !publish,
        canPublishData: false,
        canUpdateOwnMetadata: false,
        ...(publish
            ? {
                  canPublishSources: [
                      TrackSource.CAMERA,
                      TrackSource.MICROPHONE,
                  ],
              }
            : {}),
    });
    return { url: process.env.LIVEKIT_URL, token: await jwt.toJwt() };
}
async function eventually(check, label, milliseconds = 15000) {
    const until = Date.now() + milliseconds;
    do {
        const result = await check();
        if (result) return result;
        await new Promise((resolve) => setTimeout(resolve, 200));
    } while (Date.now() < until);
    throw new Error(`Timed out: ${label}`);
}
try {
    const resources = new Map(
        await Promise.all(
            [
                ["/client.js", "tests/Proof/live-inputs/client.js"],
                ["/studio-audio.js", "resources/js/lib/studio-audio.js"],
                [
                    "/clip-audio-policy.js",
                    "resources/js/lib/clip-audio-policy.js",
                ],
                ["/vdo-receiver.js", "resources/js/lib/vdo-receiver.js"],
                [
                    "/live-input-capture.js",
                    "resources/js/lib/live-input-capture.js",
                ],
                [
                    "/livekit.js",
                    "node_modules/livekit-client/dist/livekit-client.umd.js",
                ],
            ].map(async ([url, file]) => [url, await readFile(file)]),
        ),
    );
    resources.set("/native-clip.wav", tone(660, 20));
    const html =
        '<!doctype html><html><head><title>Live Inputs isolated proof</title></head><body><div id="picture"></div><script src="/livekit.js"></script><script type="module" src="/client.js"></script></body></html>';
    server = http.createServer((request, response) => {
        response.setHeader("Cache-Control", "no-store");
        response.setHeader(
            "Permissions-Policy",
            "camera=(self), microphone=(self), geolocation=()",
        );
        if (request.url === "/") {
            response.setHeader("Content-Type", "text/html");
            response.end(html);
        } else if (resources.has(request.url)) {
            const data = resources.get(request.url);
            if (request.url === "/native-clip.wav") {
                response.setHeader("Content-Type", "audio/wav");
                response.setHeader("Accept-Ranges", "bytes");
                let start = 0,
                    end = data.length - 1;
                if (request.headers.range) {
                    const range = /^bytes=(\d+)-(\d*)$/.exec(
                        request.headers.range,
                    );
                    if (
                        !range ||
                        Number(range[1]) >= data.length ||
                        (range[2] && Number(range[2]) < Number(range[1]))
                    ) {
                        response.writeHead(416, {
                            "Content-Range": `bytes */${data.length}`,
                        });
                        response.end();
                        return;
                    }
                    start = Number(range[1]);
                    end = range[2] ? Math.min(Number(range[2]), end) : end;
                    response.statusCode = 206;
                    response.setHeader(
                        "Content-Range",
                        `bytes ${start}-${end}/${data.length}`,
                    );
                }
                response.setHeader("Content-Length", end - start + 1);
                response.end(data.subarray(start, end + 1));
                return;
            }
            response.setHeader("Content-Type", "application/javascript");
            response.end(data);
        } else {
            response.writeHead(404);
            response.end();
        }
    });
    await new Promise((resolve) => server.listen(0, "127.0.0.1", resolve));
    const origin = `http://127.0.0.1:${server.address().port}`;
    const wav = join(working, "generated-main.wav");
    await writeFile(wav, tone());
    stage = "launch proof browser";
    browser = await chromium.launch({
        channel: "chrome",
        headless: true,
        args: [
            "--use-fake-device-for-media-stream",
            "--use-fake-ui-for-media-stream",
            `--use-file-for-fake-audio-capture=${wav}`,
            "--autoplay-policy=no-user-gesture-required",
        ],
    });
    report.browser = browser.version();
    const publisherContext = await browser.newContext({
        permissions: ["camera", "microphone"],
    });
    const publisher = await publisherContext.newPage();
    proofPublisher = publisher;
    stage = "load isolated proof surface";
    await publisher.goto(origin);
    await publisher.waitForFunction(() => !!window.proof);
    stage = "measure local Programme audio isolation";
    const local = await publisher.evaluate(() => window.proof.localProof());
    assert.equal(
        local.start.captures,
        2,
        "one fake permission-label grant plus one exact Main capture; no duplicate active capture",
    );
    assert.equal(local.final.captures, 2);
    for (const key of [
        "main",
        "afterRecognitionRelease",
        "previewListen",
        "unmutedListenOff",
        "transcriptionDuringMute",
    ]) {
        assert.ok(local[key].rms > 0.03, `${key} should carry Main`);
        assert.ok(
            Math.abs(local[key].frequency - 440) < 25,
            `${key} should carry 440 Hz Main, excluding 880 Hz Preview`,
        );
    }
    assert.ok(
        local.noneWithPreviewListen.rms < 0.001,
        "Preview listening must not leak into Programme None",
    );
    assert.ok(
        local.mutedWithPreviewListen.rms < 0.001,
        "Preview listening must not bypass Programme mute",
    );
    assert.ok(
        local.halfGain.rms / local.main.rms > 0.45 &&
            local.halfGain.rms / local.main.rms < 0.55,
        "Programme gain changes actual samples",
    );
    assert.equal(local.recognitionCloneEnded, true);
    assert.ok(
        Math.abs(local.preparedClip.frequency - 440) < 25,
        "prepared clip must not enter Programme",
    );
    assert.ok(
        Math.abs(local.onlyClip.frequency - 660) < 25,
        "Main mute leaves clip audio",
    );
    assert.ok(
        Math.abs(local.onlyReducedMain.frequency - 440) < 25,
        "clip mute leaves reduced Main",
    );
    assert.ok(
        local.onlyReducedMain.rms / local.main.rms > 0.22 &&
            local.onlyReducedMain.rms / local.main.rms < 0.28,
        "Main reduction is applied to actual samples",
    );
    assert.ok(
        local.mix.rms > local.onlyClip.rms,
        "both intended channels contribute to the mix",
    );
    assert.ok(local.mix.mainAmplitude > 0.01 && local.mix.clipAmplitude > 0.02);
    assert.ok(
        local.onlyClip.mainAmplitude < local.mix.mainAmplitude * 0.1,
        "Main mute must remove Main, even when the clip dominates the mix",
    );
    assert.ok(
        local.onlyReducedMain.clipAmplitude < local.mix.clipAmplitude * 0.1,
        "clip mute removes its soundtrack",
    );
    assert.ok(
        local.previewListen.previewAmplitude < 0.001,
        "Preview tone must not leak into Programme",
    );
    assert.ok(local.bothChannelsMuted.rms < 0.001);
    assert.ok(local.transcriptionWithChannelsMuted.rms > 0.03);
    report.checks.localAudioGraph = local;
    if (process.argv.includes("--native-audio")) {
        stage = "measure native media events through the accepted clip policy";
        const native = await publisher.evaluate(() =>
            window.proof.nativeAudioProof(),
        );
        const ratio = (sample) =>
            sample.mainAmplitude / native.main.mainAmplitude;
        assert.equal(native.listenAfterTake, "off");
        for (const name of ["playing", "resumed"]) {
            assert.ok(
                ratio(native[name]) > 0.22 && ratio(native[name]) < 0.28,
                `${name} reduces Main to the chosen 25% level`,
            );
            assert.ok(native[name].clipAmplitude > 0.02);
        }
        for (const name of ["paused", "clipMuted", "ended", "failed"]) {
            assert.ok(
                ratio(native[name]) > 0.9 && ratio(native[name]) < 1.1,
                `${name} restores Main`,
            );
            assert.ok(native[name].clipAmplitude < 0.001);
        }
        assert.ok(native.bothMuted.rms < 0.001);
        assert.ok(native.pausedWithExplicitMainMute.rms < 0.001);
        assert.ok(
            native.mainMuted.mainAmplitude < 0.001 &&
                native.mainMuted.clipAmplitude > 0.02,
        );
        assert.ok(
            ratio(native.manualRestore) > 0.9 &&
                native.manualRestore.clipAmplitude > 0.02,
        );
        assert.ok(native.transcriptionDuringMainMute.mainAmplitude > 0.03);
        assert.equal(native.final.captures, 2);
        assert.equal(native.final.transcriptionTrack, "live");
        assert.equal(native.staleEventAccepted, false);
        report.checks.nativeClipPolicy = native;
    }
    if (useProvider) {
        stage = "create disposable provider room";
        for (const key of [
            "LIVEKIT_URL",
            "LIVEKIT_API_KEY",
            "LIVEKIT_API_SECRET",
        ])
            assert.ok(process.env[key], `Missing ${key}`);
        provider = new RoomServiceClient(
            process.env.LIVEKIT_URL.replace(/^ws/, "http"),
            process.env.LIVEKIT_API_KEY,
            process.env.LIVEKIT_API_SECRET,
        );
        roomName = `cuepath-v11-proof-${randomUUID()}`;
        await provider.createRoom({
            name: roomName,
            maxParticipants: 2,
            emptyTimeout: 15,
            departureTimeout: 5,
        });
        // Receiver has no permission grant. A capture attempt would fail and be counted.
        const receiverContext = await browser.newContext();
        const receiver = await receiverContext.newPage();
        stage = "connect receive-only proof browser";
        await receiver.goto(origin);
        await receiver.waitForFunction(() => !!window.proof);
        await receiver.evaluate(
            (credentials) => window.proof.subscribe(credentials),
            await token("proof-receiver", false),
        );
        stage = "publish generated camera and Programme audio";
        await publisher.evaluate(
            (credentials) => window.proof.publish(credentials),
            await token("proof-publisher", true),
        );
        stage = "receive actual provider video and audio";
        const reception = await eventually(async () => {
            const value = await receiver.evaluate(() =>
                window.proof.receivedState(),
            );
            report.lastReception = value;
            return value.tracks.length === 2 &&
                value.frames > 5 &&
                value.audio?.rms > 0.01
                ? value
                : null;
        }, "remote video frames and audio samples");
        assert.equal(reception.captures, 0);
        assert.ok(Math.abs(reception.audio.frequency - 440) < 35);
        await publisher.evaluate(() => window.proof.listenTo("preview"));
        const previewListen = await receiver.evaluate(() =>
            window.proof.receivedState(),
        );
        assert.ok(Math.abs(previewListen.audio.frequency - 440) < 35);
        await publisher.evaluate(() => window.proof.setMuted(true));
        const muted = await eventually(async () => {
            const value = await receiver.evaluate(() =>
                window.proof.receivedState(),
            );
            return value.audio?.rms < 0.001 ? value : null;
        }, "remote Programme mute");
        await publisher.evaluate(async () => {
            await window.proof.listenTo("off");
            window.proof.setMuted(false);
        });
        const restored = await eventually(async () => {
            const value = await receiver.evaluate(() =>
                window.proof.receivedState(),
            );
            return value.audio?.rms > 0.01 ? value : null;
        }, "remote Main restore with listening Off");
        stage = "verify remote clip mix and individual channel mutes";
        await publisher.evaluate(() => window.proof.mixClip());
        const mix = await eventually(async () => {
            const value = await receiver.evaluate(() =>
                window.proof.receivedState(),
            );
            return value.audio?.rms > 0.1 &&
                Math.abs(value.audio.frequency - 660) < 35
                ? value
                : null;
        }, "remote clip plus reduced Main");
        await publisher.evaluate(() =>
            window.proof.setChannelMuted("main", true),
        );
        const clipOnly = await eventually(async () => {
            const value = await receiver.evaluate(() =>
                window.proof.receivedState(),
            );
            return value.audio?.clipAmplitude > 0.02 &&
                value.audio.mainAmplitude < mix.audio.mainAmplitude * 0.1
                ? value
                : null;
        }, "remote Main mute removes the Main tone");
        assert.ok(Math.abs(clipOnly.audio.frequency - 660) < 35);
        await publisher.evaluate(() => {
            window.proof.setChannelMuted("main", false);
            window.proof.setChannelMuted("clip", true);
        });
        const reducedMainOnly = await eventually(async () => {
            const value = await receiver.evaluate(() =>
                window.proof.receivedState(),
            );
            return value.audio?.rms > 0.02 &&
                value.audio.rms < 0.07 &&
                value.audio.clipAmplitude < mix.audio.clipAmplitude * 0.1 &&
                Math.abs(value.audio.frequency - 440) < 35
                ? value
                : null;
        }, "remote clip mute preserves reduced Main");
        await publisher.evaluate(() =>
            window.proof.setChannelMuted("main", true),
        );
        const bothChannelsMuted = await eventually(async () => {
            const value = await receiver.evaluate(() =>
                window.proof.receivedState(),
            );
            return value.audio?.rms < 0.001 ? value : null;
        }, "remote individual channel mutes produce silence");
        await publisher.evaluate(() => {
            window.proof.setChannelMuted("main", false);
            window.proof.setChannelMuted("clip", false);
        });
        stage = "remove inactive input while published input stays Live";
        const removal = await publisher.evaluate(() =>
            window.proof.inactiveRemoval(),
        );
        assert.equal(removal.liveId, "A");
        assert.equal(removal.activeTrack, "live");
        assert.equal(removal.inactiveTrack, "ended");
        assert.equal(removal.activeProtected, true);
        assert.equal(removal.main, "ready");
        const afterRemoval = await receiver.evaluate(() =>
            window.proof.receivedState(),
        );
        assert.ok(afterRemoval.frames > bothChannelsMuted.frames);
        assert.ok(afterRemoval.audio.rms > 0.01);
        report.checks.livekitTransport = {
            reception,
            previewListen,
            muted,
            restored,
            mix,
            clipOnly,
            reducedMainOnly,
            bothChannelsMuted,
            removal,
            afterRemoval,
            participantCount: (await provider.listParticipants(roomName))
                .length,
        };
        await receiver.evaluate(() => window.proof.close());
    }
    if (useVdo) {
        stage = "VDO.Ninja receiver waiting without a sender";
        const vdoId = `cuepathProof${randomUUID().replaceAll("-", "")}`;
        const viewerContext = await browser.newContext();
        const viewer = await viewerContext.newPage();
        await viewer.goto(origin);
        await viewer.waitForFunction(() => !!window.proof);
        const initial = await viewer.evaluate(
            (url) => window.proof.vdoStart(url),
            `https://vdo.ninja/?view=${vdoId}`,
        );
        await new Promise((resolve) => setTimeout(resolve, 4000));
        const waiting = await viewer.evaluate(() => window.proof.vdoState());
        assert.equal(initial.capturePermission, "autoplay");
        assert.equal(waiting.status, "waiting");
        assert.equal(waiting.captures, 0);
        stage = "VDO.Ninja generated sender connection";
        const senderContext = await browser.newContext({
            permissions: ["camera", "microphone"],
        });
        const sender = await senderContext.newPage();
        await sender.goto(
            `https://vdo.ninja/?push=${vdoId}&webcam&autostart&easyexit`,
            { waitUntil: "domcontentloaded", timeout: 20000 },
        );
        stage = "VDO.Ninja receiver decoded-picture readiness";
        const ready = await eventually(
            async () => {
                const value = await viewer.evaluate(() =>
                    window.proof.vdoState(),
                );
                report.lastVdo = value;
                report.vdoSenderVideo = await sender
                    .locator("video")
                    .evaluateAll((videos) =>
                        videos.map((video) => ({
                            ready: video.readyState,
                            width: video.videoWidth,
                            frames:
                                video.getVideoPlaybackQuality?.()
                                    .totalVideoFrames || 0,
                            audioTracks:
                                video.srcObject?.getAudioTracks?.().length ??
                                null,
                        })),
                    );
                report.vdoReceiverVideo = await viewer
                    .frameLocator("#vdo-proof")
                    .locator("video")
                    .evaluateAll((videos) =>
                        videos.map((video) => ({
                            ready: video.readyState,
                            width: video.videoWidth,
                            frames:
                                video.getVideoPlaybackQuality?.()
                                    .totalVideoFrames || 0,
                        })),
                    );
                return value.status === "ready" ? value : null;
            },
            "VDO receiver readiness from iframe statistics",
            25000,
        );
        assert.equal(ready.captures, 0);
        report.checks.vdoReceiver = {
            waiting,
            ready,
            generatedSender: true,
            noAudioRequested: true,
        };
        await sender.close();
        const interrupted = await eventually(
            async () => {
                const value = await viewer.evaluate(() =>
                    window.proof.vdoState(),
                );
                return value.status === "interrupted" ? value : null;
            },
            "VDO sender loss becomes Interrupted",
            16000,
        );
        report.checks.vdoReceiver.interrupted = interrupted;
        await viewer.evaluate(() => window.proof.close());
    }
    await publisher.evaluate(() => window.proof.close());
    report.passed = true;
} catch (error) {
    if (
        stage === "measure native media events through the accepted clip policy"
    ) {
        try {
            report.nativeDiagnostics = await proofPublisher.evaluate(
                () => window.nativeAudioProofState,
            );
        } catch {}
    }
    // Do not log SDK messages, credentials, private URLs or browser network logs.
    report.passed = false;
    report.failedStage = stage;
    report.failure =
        error instanceof assert.AssertionError
            ? error.message
            : error.message?.startsWith("Timed out:")
              ? error.message
              : `${error.name}: proof step failed; inspect locally without sharing private provider details`;
    process.exitCode = 1;
} finally {
    clearTimeout(deadline);
    await browser?.close().catch(() => {});
    if (roomName) {
        try {
            await provider.deleteRoom(roomName);
            report.providerRoomRemoved = true;
        } catch {
            report.providerRoomRemoved = false;
            process.exitCode = 1;
        }
    }
    if (server) await new Promise((resolve) => server.close(resolve));
    await rm(working, { recursive: true, force: true });
    console.log(JSON.stringify(report, null, 2));
}
