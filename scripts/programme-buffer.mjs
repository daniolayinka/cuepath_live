// The supervisor gives this isolated browser only the programme's read-only link.
import { chromium } from "@playwright/test";
import { spawn } from "node:child_process";
import { once } from "node:events";
import { join } from "node:path";

let input = "";
for await (const chunk of process.stdin) input += chunk;
const {
    url,
    directory,
    localRecording = false,
    pictureDelayMs = 0,
    ffmpeg = "ffmpeg",
} = JSON.parse(input);
if (
    !Number.isInteger(pictureDelayMs) ||
    pictureDelayMs < 0 ||
    pictureDelayMs > 1000
)
    process.exit(1);
let remuxDone;
async function sendRecordingBytes(chunk) {
    const size = Buffer.alloc(4);
    size.writeUInt32BE(chunk.length);
    process.stdout.write(size);
    if (!process.stdout.write(chunk)) await once(process.stdout, "drain");
}
let browser,
    encoder,
    finishing = false;
async function finish(code) {
    if (finishing) return;
    finishing = true;
    encoder?.stdin.destroy();
    encoder?.kill("SIGTERM");
    await browser?.close().catch(() => {});
    process.exit(code);
}
process.on("SIGTERM", () => finish(0));
process.on("SIGINT", () => finish(0));
try {
    browser = await chromium.launch({
        channel: "chrome",
        headless: true,
        chromiumSandbox: true,
        ignoreDefaultArgs: ["--mute-audio"],
        args: [
            "--auto-accept-this-tab-capture",
            "--autoplay-policy=no-user-gesture-required",
        ],
    });
    const page = await browser.newPage({
        viewport: { width: 1920, height: 1080 },
    });
    await page.goto(url, { waitUntil: "domcontentloaded" });
    await page.locator(".obs-output").waitFor({ state: "attached" });
    // Capture only the audience surface, including when a local development toolbar is installed.
    await page.addStyleTag({
        content: "body > :not(#app) { visibility: hidden !important; }",
    });
    const nativeMime = "video/mp4;codecs=avc1.42E01E,mp4a.40.2";
    const convertAudio = localRecording && !(await page.evaluate(
        (type) => MediaRecorder.isTypeSupported(type), nativeMime,
    ));
    const captureMime = convertAudio ? "video/mp4;codecs=avc1.42E01E,opus" : nativeMime;
    if (localRecording && (pictureDelayMs || convertAudio)) {
        // Linux Chrome can encode H.264 with Opus when native AAC is unavailable.
        const shift = pictureDelayMs / 1000;
        encoder = spawn(
            ffmpeg,
            [
                "-nostdin",
                "-loglevel",
                "error",
                "-probesize",
                "32768",
                "-analyzeduration",
                "0",
                "-f",
                "mp4",
                "-i",
                "pipe:0",
                "-map",
                "0:v:0",
                "-map",
                "0:a:0",
                "-c:v",
                "copy",
                "-c:a",
                convertAudio ? "aac" : "copy",
                ...(pictureDelayMs ? ["-bsf:v", `setts=pts=PTS+${shift}/TB:dts=DTS+${shift}/TB`] : []),
                "-movflags",
                "+delay_moov+default_base_moof+frag_keyframe",
                "-frag_duration",
                "1000000",
                "-flush_packets",
                "1",
                "-f",
                "mp4",
                "pipe:1",
            ],
            { stdio: ["pipe", "pipe", "ignore"] },
        );
        const exited = once(encoder, "close").then(([code]) => {
            if (code !== 0) throw Error("MP4 timing adjustment failed");
        });
        remuxDone = Promise.all([
            exited,
            (async () => {
                for await (const chunk of encoder.stdout)
                    await sendRecordingBytes(chunk);
            })(),
        ]);
        remuxDone.catch(() => finish(1));
        encoder.stdin.on("error", () => finish(1));
    } else if (!localRecording) {
        encoder = spawn(
            "ffmpeg",
            [
                "-nostdin",
                "-loglevel",
                "error",
                "-i",
                "pipe:0",
                "-map",
                "0:v:0",
                "-map",
                "0:a:0",
                "-c",
                "copy",
                "-f",
                "hls",
                "-hls_time",
                "1",
                "-hls_list_size",
                "30",
                "-hls_flags",
                "delete_segments+temp_file",
                "-hls_segment_filename",
                join(directory, "segment-%09d.ts"),
                join(directory, "index.m3u8"),
            ],
            { stdio: ["pipe", "ignore", "ignore"] },
        );
        encoder.on("error", () => finish(1));
        encoder.on("exit", () => finish(1));
        encoder.stdin.on("error", () => finish(1));
    }
    page.on("crash", () => finish(1));
    browser.on("disconnected", () => finish(1));
    const parent = process.ppid;
    setInterval(() => {
        if (process.ppid !== parent) finish(1);
    }, 1000).unref();
    await page.exposeFunction("writeProgrammeChunk", async (data) => {
        const chunk = Buffer.from(data, "base64");
        if (!encoder) return sendRecordingBytes(chunk);
        if (!encoder.stdin.write(chunk)) await once(encoder.stdin, "drain");
    });
    await page.exposeFunction("endProgrammeCapture", () => finish(1));
    if (localRecording) {
        await page.exposeFunction("completeLocalRecording", async () => {
            if (remuxDone) {
                encoder.stdin.end();
                await remuxDone;
            }
            await new Promise((resolve) =>
                process.stdout.write(Buffer.alloc(4), resolve),
            );
            await finish(0);
        });
        process.on("SIGUSR1", () =>
            page
                .evaluate(() =>
                    window.dispatchEvent(new Event("cuepath:stop-recording")),
                )
                .catch(() => finish(1)),
        );
    }
    await page.evaluate(async ({ localRecording, captureMime }) => {
        const stream = await navigator.mediaDevices.getDisplayMedia({
            preferCurrentTab: true,
            systemAudio: "exclude",
            surfaceSwitching: "exclude",
            video: { displaySurface: "browser", frameRate: 30 },
            audio: { suppressLocalAudioPlayback: true },
        });
        if (
            stream.getVideoTracks()[0]?.getSettings().displaySurface !==
                "browser" ||
            !stream.getAudioTracks().length
        ) {
            stream.getTracks().forEach((t) => t.stop());
            throw Error("Programme tab capture unavailable");
        }
        await stream
            .getVideoTracks()[0]
            .applyConstraints({ frameRate: { min: 5, ideal: 30, max: 30 } });
        let recordingMain, recordingFeed;
        let capture = stream;
        if (localRecording) {
            const audio = new AudioContext();
            await audio.resume();
            const programme = audio.createMediaStreamDestination();
            const tabSound = audio.createMediaStreamSource(stream);
            tabSound.connect(programme);
            function createInput() {
                const gain = audio.createGain();
                gain.connect(programme);
                let source, currentTrack;
                return (track, volume = 1) => {
                    gain.gain.value = volume;
                    if (track === currentTrack) return;
                    source?.disconnect();
                    currentTrack = track;
                    source = track ? audio.createMediaStreamSource(new MediaStream([track])) : null;
                    source?.connect(gain);
                };
            }
            recordingMain = createInput();
            recordingFeed = createInput();
            capture = new MediaStream([...stream.getVideoTracks(), ...programme.stream.getAudioTracks()]);
        }
        const recorder = new MediaRecorder(capture, {
            mimeType: captureMime,
            videoBitsPerSecond: 3500000,
            audioBitsPerSecond: 128000,
            videoKeyFrameIntervalDuration: 1000,
        });
        let writing = Promise.resolve(),
            pending = 0;
        recorder.ondataavailable = ({ data }) => {
            if (!data.size) return;
            if (++pending > 16) {
                window.endProgrammeCapture();
                return;
            }
            writing = writing
                .then(async () => {
                    const reader = new FileReader();
                    const encoded = new Promise((resolve, reject) => {
                        reader.onload = () =>
                            resolve(
                                reader.result.slice(
                                    reader.result.lastIndexOf(",") + 1,
                                ),
                            );
                        reader.onerror = reject;
                    });
                    reader.readAsDataURL(data);
                    await window.writeProgrammeChunk(await encoded);
                    pending--;
                })
                .catch(() => window.endProgrammeCapture());
        };
        recorder.onerror = recorder.onstop = () => window.endProgrammeCapture();
        if (localRecording) {
            window.addEventListener(
                "cuepath:stop-recording",
                () => recorder.stop(),
                { once: true },
            );
            recorder.onstop = () =>
                writing.then(() => window.completeLocalRecording());
        }
        recorder.start(localRecording ? 1000 : 500);
        window.dispatchEvent(new CustomEvent("cuepath:programme-capture-ready", { detail: { recordingMain, recordingFeed } }));
    }, { localRecording, captureMime });
} catch {
    // Never log the private receiver URL or browser exception text.
    await finish(1);
}
