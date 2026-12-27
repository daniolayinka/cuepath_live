// Real Chrome tab capture + FFmpeg, using a loopback fixture with no account or media credentials.
import assert from "node:assert/strict";
import { spawn, execFileSync } from "node:child_process";
import { once } from "node:events";
import { mkdtemp, readFile, rm } from "node:fs/promises";
import { createServer } from "node:http";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { setTimeout as sleep } from "node:timers/promises";

const directory = await mkdtemp(join(tmpdir(), "cuepath-segment-proof-"));
const server = createServer((_, response) => {
    response.setHeader("Content-Type", "text/html");
    response.end(`<main class="obs-output">Standby</main><script>
        const ctx = new AudioContext(), tone = ctx.createOscillator(), gain = ctx.createGain();
        gain.gain.value = 0.1;
        tone.connect(gain).connect(ctx.destination);
        tone.start();
        ctx.resume();
    </script>`);
});
server.listen(0, "127.0.0.1");
await once(server, "listening");
const worker = spawn(process.execPath, ["scripts/programme-buffer.mjs"], { stdio: ["pipe", "ignore", "inherit"] });
const stopped = once(worker, "exit");
worker.stdin.end(JSON.stringify({ directory, url: `http://127.0.0.1:${server.address().port}/` }));
try {
    let playlist = "";
    for (let attempt = 0; attempt < 45; attempt++) {
        await sleep(1000);
        assert.equal(worker.exitCode, null, "renderer exited early");
        playlist = await readFile(join(directory, "index.m3u8"), "utf8").catch(() => "");
        const seconds = [...playlist.matchAll(/^#EXTINF:([\d.]+)/gm)].reduce((sum, match) => sum + Number(match[1]), 0);
        if (seconds >= 7) break;
    }
    const segments = playlist.match(/segment-\d+\.ts/g) || [];
    assert.ok(segments.length >= 6, "six seconds of completed segments");
    const path = join(directory, segments.at(-2));
    const codecs = execFileSync("ffprobe", ["-v", "error", "-show_entries", "stream=codec_name", "-of", "csv=p=0", path], { encoding: "utf8" });
    assert.match(codecs, /h264/);
    assert.match(codecs, /aac/);
    const pcm = execFileSync("ffmpeg", ["-loglevel", "error", "-i", path, "-map", "0:a:0", "-f", "s16le", "pipe:1"]);
    assert.ok(pcm.some((byte) => byte), "outgoing programme audio must be audible");
    console.log("PASS stationary picture produces a playable rolling H.264/AAC window with audible programme sound");
} finally {
    worker.kill("SIGTERM");
    await stopped;
    server.close();
    await rm(directory, { recursive: true, force: true });
}
