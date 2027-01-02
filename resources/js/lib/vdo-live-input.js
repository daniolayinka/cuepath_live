import { vdoReceiverUrl } from "./vdo-receiver";
// Receive actual video tracks rather than a screenshot or captured Studio tab.
export async function createVdoLiveInput(
    value,
    { changed = () => {}, streamChanged = () => {} } = {},
) {
    const url = new URL(vdoReceiverUrl(value));
    const module = await import("@vdoninja/sdk/browser");
    const SDK = module.default || module.VDONinjaSDK || window.VDONinjaSDK;
    if (!SDK) throw Error("VDO.Ninja receiver could not start.");
    const client = new SDK({
        salt: url.searchParams.get("salt") || "vdo.ninja",
        ...(url.searchParams.has("password")
            ? {
                  password:
                      url.searchParams.get("password") === "false"
                          ? false
                          : url.searchParams.get("password"),
              }
            : {}),
        debug: false,
    });
    const stream = new MediaStream();
    let closed = false,
        peer,
        timer,
        lastFrames = 0,
        lastProgress = Date.now();
    client.addEventListener("track", (event) => {
        if (closed) return;
        const track = event.detail.track;
        if (!["video", "audio"].includes(track.kind)) {
            track.stop();
            return;
        }
        for (const old of stream
            .getTracks()
            .filter((old) => old.kind === track.kind)) {
            stream.removeTrack(old);
            old.stop();
        }
        stream.addTrack(track);
        stream.dispatchEvent(new MediaStreamTrackEvent("addtrack", { track }));
        if (track.kind === "video") {
            track.addEventListener("mute", () => changed("interrupted"));
            track.addEventListener("ended", () => changed("interrupted"));
            track.addEventListener("unmute", () => changed("connecting"));
            changed("connecting");
        }
        streamChanged(stream);
    });
    client.addEventListener("disconnected", () => {
        if (!closed) changed("interrupted");
    });
    changed("waiting");
    try {
        await client.connect();
        if (!closed)
            peer = await client.view(url.searchParams.get("view"), {
                audio: true,
                video: true,
                downloads: false,
                allowresources: false,
            });
    } catch {
        await client.disconnect().catch(() => {});
        throw Error(
            "VDO.Ninja could not connect. Check the receiver link, sender and network.",
        );
    }
    timer = setInterval(async () => {
        if (closed || !peer) return;
        try {
            const report = await peer.getStats();
            let frames = 0;
            report.forEach((s) => {
                if (
                    s.type === "inbound-rtp" &&
                    (s.kind === "video" || s.mediaType === "video")
                )
                    frames += s.framesDecoded || 0;
            });
            if (frames > lastFrames) {
                lastFrames = frames;
                lastProgress = Date.now();
                changed("ready");
            } else if (lastFrames > 0 && Date.now() - lastProgress > 6000)
                changed("interrupted");
        } catch {
            changed("interrupted");
        }
    }, 1000);
    return {
        stream,
        dispose: async () => {
            closed = true;
            clearInterval(timer);
            stream.getTracks().forEach((t) => t.stop());
            await client.disconnect();
        },
    };
}
