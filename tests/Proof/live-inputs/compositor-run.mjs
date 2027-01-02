// Opt-in proof using the existing configured service. Two disposable rooms;
// fake source devices, one dedicated tab compositor, one receive-only viewer.
// node --use-system-ca --env-file=.env tests/Proof/live-inputs/compositor-run.mjs
import assert from "node:assert/strict";
import http from "node:http";
import { readFile, writeFile, mkdtemp, rm } from "node:fs/promises";
import { tmpdir } from "node:os";
import { join, resolve } from "node:path";
import { randomUUID } from "node:crypto";
import { build } from "vite";
import vue from "@vitejs/plugin-vue";
import { chromium } from "playwright-core";
import {
    AccessToken,
    RoomServiceClient,
    TrackSource,
} from "livekit-server-sdk";

const report = {
    generatedMedia: true,
    secondPhysicalSystem: false,
    topology: "dedicated compositor candidate",
    checks: {},
};
const temporary = await mkdtemp(
    join(tmpdir(), "cuepath-v11-compositor-proof-"),
);
const names = [
    `cuepath-v11-source-${randomUUID()}`,
    `cuepath-v11-programme-${randomUUID()}`,
];
let browser,
    server,
    provider,
    compositorPage,
    stage = "compile existing Graphic component";
const created = [];
await writeFile(
    join(temporary, "cleanup.json"),
    JSON.stringify({ rooms: names }),
);
const deadline = setTimeout(() => {
    browser?.close().catch(() => {});
}, 150000);
async function credentials(room, identity, publish, sources = []) {
    const token = new AccessToken(
        process.env.LIVEKIT_API_KEY,
        process.env.LIVEKIT_API_SECRET,
        { identity, ttl: 180 },
    );
    token.addGrant({
        roomJoin: true,
        room,
        canPublish: publish,
        canSubscribe: !publish,
        canPublishData: false,
        canUpdateOwnMetadata: false,
        ...(publish ? { canPublishSources: sources } : {}),
    });
    return { url: process.env.LIVEKIT_URL, token: await token.toJwt() };
}
async function eventually(check, label, timeout = 20000) {
    const end = Date.now() + timeout;
    do {
        const value = await check();
        if (value) return value;
        await new Promise((resolve) => setTimeout(resolve, 250));
    } while (Date.now() < end);
    throw new Error(`Timed out: ${label}`);
}
function wave() {
    const samples = 48000 * 30,
        buffer = Buffer.alloc(44 + samples * 2);
    buffer.write("RIFF", 0);
    buffer.writeUInt32LE(buffer.length - 8, 4);
    buffer.write("WAVEfmt ", 8);
    buffer.writeUInt32LE(16, 16);
    buffer.writeUInt16LE(1, 20);
    buffer.writeUInt16LE(1, 22);
    buffer.writeUInt32LE(48000, 24);
    buffer.writeUInt32LE(96000, 28);
    buffer.writeUInt16LE(2, 32);
    buffer.writeUInt16LE(16, 34);
    buffer.write("data", 36);
    buffer.writeUInt32LE(samples * 2, 40);
    for (let i = 0; i < samples; i++)
        buffer.writeInt16LE(
            Math.round(
                0.25 * 32767 * Math.sin((2 * Math.PI * 440 * i) / 48000),
            ),
            44 + i * 2,
        );
    return buffer;
}
try {
    for (const name of ["LIVEKIT_URL", "LIVEKIT_API_KEY", "LIVEKIT_API_SECRET"])
        assert.ok(process.env[name], `Missing ${name}`);
    const compiled = await build({
        configFile: false,
        plugins: [vue()],
        define: {
            "process.env.NODE_ENV": JSON.stringify("production"),
            __VUE_OPTIONS_API__: false,
            __VUE_PROD_DEVTOOLS__: false,
            __VUE_PROD_HYDRATION_MISMATCH_DETAILS__: false,
        },
        logLevel: "silent",
        build: {
            write: false,
            minify: false,
            lib: {
                entry: resolve("tests/Proof/live-inputs/compositor.js"),
                formats: ["iife"],
                name: "CuePathCompositorProof",
                fileName: () => "compositor.js",
            },
        },
    });
    const resources = new Map(
        await Promise.all(
            [
                ["/client.js", "tests/Proof/live-inputs/client.js"],
                ["/studio-audio.js", "resources/js/lib/studio-audio.js"],
                [
                    "/live-input-capture.js",
                    "resources/js/lib/live-input-capture.js",
                ],
                ["/vdo-receiver.js", "resources/js/lib/vdo-receiver.js"],
                [
                    "/livekit.js",
                    "node_modules/livekit-client/dist/livekit-client.umd.js",
                ],
            ].map(async ([url, file]) => [url, await readFile(file)]),
        ),
    );
    for (const bundle of Array.isArray(compiled) ? compiled : [compiled])
        for (const output of bundle.output)
            resources.set(
                `/${output.fileName}`,
                output.type === "chunk" ? output.code : output.source,
            );
    const css = (await readFile("resources/css/app.css", "utf8")).replace(
        /^@(?:import|source).*;\s*$/gm,
        "",
    );
    const surface = `<!doctype html><html><head><title>CuePath dedicated composition proof</title><style>${css}\nhtml,body,#stage{margin:0;width:100%;height:100%;background:#000;overflow:hidden}.canvas{transform:scale(calc(100vw / 1920px));transform-origin:0 0}.proof-picture{position:absolute;inset:0;width:1920px;height:1080px;border:0;background:#000}.proof-picture video{width:100%;height:100%;object-fit:contain}audio{display:none}</style></head><body><div id="stage"></div><script src="/livekit.js"></script><script src="/compositor.js"></script></body></html>`;
    const normal =
        '<!doctype html><html><head><title>Isolated proof receiver</title></head><body><div id="picture"></div><script src="/livekit.js"></script><script type="module" src="/client.js"></script></body></html>';
    server = http.createServer((request, response) => {
        response.setHeader("Cache-Control", "no-store");
        response.setHeader(
            "Permissions-Policy",
            request.url === "/compositor"
                ? "camera=(), microphone=()"
                : "camera=(self), microphone=(self)",
        );
        if (["/", "/compositor"].includes(request.url)) {
            response.setHeader("Content-Type", "text/html");
            response.end(
                request.url === "/compositor"
                    ? surface.replace(
                          '<div id="stage"></div>',
                          '<div id="stage"></div><button id="begin" style="position:fixed;z-index:10000;top:10px;left:10px">Start isolated proof</button>',
                      )
                    : normal,
            );
        } else if (resources.has(request.url)) {
            response.setHeader("Content-Type", "application/javascript");
            response.end(resources.get(request.url));
        } else {
            response.writeHead(404);
            response.end();
        }
    });
    await new Promise((resolve) => server.listen(0, "127.0.0.1", resolve));
    const origin = `http://127.0.0.1:${server.address().port}`;
    await writeFile(join(temporary, "main.wav"), wave());
    stage = "launch generated source and dedicated compositor";
    browser = await chromium.launch({
        channel: "chrome",
        headless: true,
        ignoreDefaultArgs: ["--mute-audio"],
        args: [
            "--use-fake-device-for-media-stream",
            `--use-file-for-fake-audio-capture=${join(temporary, "main.wav")}`,
            "--autoplay-policy=no-user-gesture-required",
            "--auto-accept-this-tab-capture",
            "--enable-usermedia-screen-capturing",
            "--allow-http-screen-capture",
        ],
    });
    report.browser = browser.version();
    provider = new RoomServiceClient(
        process.env.LIVEKIT_URL.replace(/^ws/, "http"),
        process.env.LIVEKIT_API_KEY,
        process.env.LIVEKIT_API_SECRET,
        { requestTimeout: 8, failover: false },
    );
    stage = "create disposable source and Programme rooms";
    for (const name of names) {
        await provider.createRoom({
            name,
            maxParticipants: 2,
            emptyTimeout: 15,
            departureTimeout: 5,
        });
        created.push(name);
    }
    const sourceContext = await browser.newContext({
        permissions: ["camera", "microphone"],
    });
    const source = await sourceContext.newPage();
    stage = "load isolated source proof modules";
    source.on("pageerror", (error) => {
        report.sourcePageError = error.name;
    });
    await source.goto(origin);
    await source.waitForFunction(() => !!window.proof);
    stage = "capture and measure generated source audio";
    await source.evaluate(() => window.proof.localProof());
    stage = "publish isolated source tracks";
    await source.evaluate(
        (credentials) => window.proof.publish(credentials),
        await credentials(names[0], "source-owner", true, [
            TrackSource.CAMERA,
            TrackSource.MICROPHONE,
        ]),
    );
    const compositorContext = await browser.newContext({
        viewport: { width: 1280, height: 720 },
    });
    const compositor = await compositorContext.newPage();
    compositorPage = compositor;
    stage = "load compiled compositor proof modules";
    compositor.on("pageerror", (error) => {
        report.compositorPageError = error.name;
    });
    await compositor.goto(`${origin}/compositor`);
    await compositor.waitForFunction(() => !!window.programmeProof);
    stage = "capture and publish the dedicated clean tab";
    await compositor.evaluate(
        (options) => window.programmeProof.configure(options),
        {
            source: await credentials(names[0], "compositor-input", false),
            destination: await credentials(
                names[1],
                "compositor-output",
                true,
                [TrackSource.SCREEN_SHARE, TrackSource.SCREEN_SHARE_AUDIO],
            ),
        },
    );
    await compositor
        .getByRole("button", { name: "Start isolated proof" })
        .click();
    await compositor.waitForFunction(() => {
        const state = window.programmeProof.state();
        return state.started || state.startError;
    });
    assert.equal(
        (await compositor.evaluate(() => window.programmeProof.state()))
            .started,
        true,
        "the dedicated compositor must start without requesting hardware capture",
    );
    const viewerContext = await browser.newContext();
    const viewer = await viewerContext.newPage();
    await viewer.goto(origin);
    await viewer.waitForFunction(() => !!window.proof);
    await viewer.evaluate(
        (credentials) => window.proof.subscribe(credentials),
        await credentials(names[1], "programme-viewer", false),
    );
    stage = "receive composed picture, existing graphic and Programme audio";
    const initial = await eventually(async () => {
        const value = await viewer.evaluate(() => window.proof.receivedState());
        return value.frames > 5 && value.audio?.mainAmplitude > 0.02
            ? value
            : null;
    }, "composed Programme video/audio");
    assert.equal(initial.captures, 0);
    const pixel = await viewer.locator("video").evaluate((video) => {
        const canvas = document.createElement("canvas");
        canvas.width = 160;
        canvas.height = 90;
        const context = canvas.getContext("2d");
        context.drawImage(video, 0, 0, 160, 90);
        return [...context.getImageData(136, 76, 1, 1).data];
    });
    assert.ok(
        Math.abs(pixel[0] - 18) < 30 &&
            Math.abs(pixel[1] - 52) < 30 &&
            Math.abs(pixel[2] - 86) < 30,
        "existing lower-third background must be visible in the transmitted video",
    );
    report.checks.initialProgramme = {
        reception: initial,
        overlayPixel: pixel,
        compositor: await compositor.evaluate(() =>
            window.programmeProof.state(),
        ),
    };
    await compositor.evaluate(() => window.programmeProof.changeText());
    const afterText = await viewer.evaluate(() => window.proof.receivedState());
    assert.ok(afterText.frames > initial.frames);
    assert.ok(afterText.audio.mainAmplitude > 0.02);
    report.checks.textPreservesMedia = afterText;
    stage = "prepare VDO picture without changing Programme";
    const streamId = `cuepathProof${randomUUID().replaceAll("-", "")}`;
    await compositor.evaluate(
        (url) => window.programmeProof.prepareRemote(url),
        `https://vdo.ninja/?view=${streamId}`,
    );
    const sender = await sourceContext.newPage();
    await sender.goto(
        `https://vdo.ninja/?push=${streamId}&webcam&autostart&easyexit`,
        { waitUntil: "domcontentloaded", timeout: 20000 },
    );
    const prepared = await eventually(
        async () => {
            const value = await compositor.evaluate(() =>
                window.programmeProof.state(),
            );
            return value.remoteStatus === "ready" ? value : null;
        },
        "prepared remote picture",
        25000,
    );
    assert.equal(prepared.picture, "local");
    await compositor.evaluate(() => window.programmeProof.takeRemote());
    const remoteProgramme = await viewer.evaluate(() =>
        window.proof.receivedState(),
    );
    assert.ok(remoteProgramme.audio.mainAmplitude > 0.02);
    assert.equal(remoteProgramme.captures, 0);
    report.checks.remotePicture = {
        prepared,
        afterTake: await compositor.evaluate(() =>
            window.programmeProof.state(),
        ),
        reception: remoteProgramme,
    };
    stage = "remote picture loss leaves independent Main audio running";
    await sender.close();
    await eventually(
        async () =>
            (await compositor.evaluate(() => window.programmeProof.state()))
                .remoteStatus === "interrupted",
        "remote input interruption",
        16000,
    );
    const afterLoss = await viewer.evaluate(() => window.proof.receivedState());
    assert.ok(afterLoss.audio.mainAmplitude > 0.02);
    report.checks.pictureFailurePreservesMain = afterLoss;
    report.participantCounts = await Promise.all(
        names.map(
            async (name) => (await provider.listParticipants(name)).length,
        ),
    );
    await compositor.evaluate(() => window.programmeProof.close());
    await source.evaluate(() => window.proof.close());
    await viewer.evaluate(() => window.proof.close());
    report.passed = true;
} catch (error) {
    try {
        report.compositorState = await compositorPage?.evaluate(() =>
            window.programmeProof?.state(),
        );
    } catch {}
    report.passed = false;
    report.failedStage = stage;
    report.failure =
        error instanceof assert.AssertionError ||
        error.message?.startsWith("Timed out:")
            ? error.message
            : `${error.name}: proof step failed; private provider details withheld`;
    process.exitCode = 1;
} finally {
    clearTimeout(deadline);
    await browser?.close().catch(() => {});
    report.roomsRemoved = true;
    for (const name of names)
        try {
            await provider?.deleteRoom(name);
        } catch (error) {
            if (error.code !== "not_found") report.roomsRemoved = false;
        }
    if (provider) {
        try {
            report.roomsRemoved =
                (await provider.listRooms(names)).length === 0;
        } catch {
            report.roomsRemoved = false;
        }
    }
    if (server) await new Promise((resolve) => server.close(resolve));
    if (report.roomsRemoved)
        await rm(temporary, { recursive: true, force: true });
    else {
        report.cleanupManifest = join(temporary, "cleanup.json");
        process.exitCode = 1;
    }
    console.log(JSON.stringify(report, null, 2));
}
