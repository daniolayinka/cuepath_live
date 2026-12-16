// Provider-specific receiver proof. It exposes readiness, not cross-origin
// MediaStream tracks. A normalisation bridge remains a separate architecture gate.
export function vdoReceiverUrl(value) {
    let input;
    try {
        input = new URL(value);
    } catch {
        throw new Error("Enter a supported VDO.Ninja receiver link.");
    }
    if (
        input.origin !== "https://vdo.ninja" ||
        input.pathname !== "/" ||
        input.username ||
        input.password ||
        input.hash
    )
        throw new Error(
            "Use a VDO.Ninja receiver link from the supported provider.",
        );
    const ids = input.searchParams.getAll("view");
    if (
        ids.length !== 1 ||
        !/^[a-zA-Z0-9_-]{1,128}$/.test(ids[0]) ||
        input.searchParams.has("push") ||
        input.searchParams.has("room") ||
        input.searchParams.has("scene")
    )
        throw new Error(
            "Use a receiver link for one stream, rather than a sender or scene link.",
        );
    // Reconstruct from known receiver options; never load arbitrary provider
    // flags, external websites, sender settings or camera/microphone options.
    const receiver = new URL("https://vdo.ninja/");
    receiver.searchParams.set("view", ids[0]);
    for (const name of ["password", "salt"])
        if (input.searchParams.has(name)) {
            const options = input.searchParams.getAll(name);
            if (options.length !== 1 || options[0].length > 256)
                throw new Error(
                    "The receiver link has unsupported access options.",
                );
            receiver.searchParams.set(name, options[0]);
        }
    receiver.searchParams.set("cleanoutput", "");
    receiver.searchParams.set("noaudio", "");
    return receiver.href;
}

function decodedFrames(value) {
    const seen = new WeakSet();
    let count = 0,
        visited = 0;
    function inspect(node, depth) {
        if (
            !node ||
            typeof node !== "object" ||
            depth > 10 ||
            seen.has(node) ||
            ++visited > 1000
        )
            return;
        seen.add(node);
        // Decoded picture evidence, not iframe-load or signalling connectivity.
        // Current VDO iframe stats expose _decodeFrames, rather than the raw
        // RTCStats framesDecoded name. Both refer to decoded inbound pictures.
        const frames = node.framesDecoded ?? node._decodeFrames;
        if (Number.isFinite(frames)) count += Math.max(0, frames);
        for (const child of Object.values(node)) inspect(child, depth + 1);
    }
    inspect(value, 0);
    return count;
}

export function createVdoReceiver(
    frame,
    value,
    { env = window, changed = () => {}, staleMs = 10000 } = {},
) {
    const url = vdoReceiverUrl(value);
    const origin = "https://vdo.ninja";
    const callback = `cuepath-receiver-${env.crypto.randomUUID()}`;
    let status = "waiting",
        disposed = false,
        lastFrames = 0,
        lastProgress = 0;
    const diagnostics = {
        scopedMessages: 0,
        matchedCallbacks: 0,
        statsResponses: 0,
        statsType: "none",
        decodedFrames: 0,
    };
    function notify(next) {
        status = next;
        changed({ status });
    }
    function request() {
        if (disposed) return;
        frame.contentWindow?.postMessage(
            { getFreshStats: true, cib: callback },
            origin,
        );
        frame.contentWindow?.postMessage({ mute: true }, origin);
        if (lastProgress && Date.now() - lastProgress > staleMs)
            notify("interrupted");
    }
    function message(event) {
        if (
            disposed ||
            event.origin !== origin ||
            event.source !== frame.contentWindow ||
            !event.data ||
            typeof event.data !== "object"
        )
            return;
        diagnostics.scopedMessages++;
        if (event.data.cib !== callback) return;
        diagnostics.matchedCallbacks++;
        if (event.data.stats !== undefined) diagnostics.statsResponses++;
        diagnostics.statsType = typeof event.data.stats;
        // VDO's peer collections may be labelled outbound_stats even when
        // they contain receiving-peer decode counters. Read only decode
        // counters, never encoded/sent-frame counters, across the response.
        const frames = decodedFrames(event.data.stats);
        diagnostics.decodedFrames = frames;
        if (frames < lastFrames) lastFrames = 0;
        if (frames > lastFrames) {
            lastFrames = frames;
            lastProgress = Date.now();
            // Recovery becomes Ready for Preview only. It never issues a take.
            notify("ready");
        }
    }
    function loaded() {
        request();
    }
    frame.allow = "autoplay";
    frame.referrerPolicy = "no-referrer";
    frame.title = "Live input receiver";
    frame.addEventListener("load", loaded);
    env.addEventListener("message", message);
    frame.src = url;
    const timer = env.setInterval(request, 2000);
    notify("waiting");
    function dispose() {
        disposed = true;
        env.clearInterval(timer);
        env.removeEventListener("message", message);
        frame.removeEventListener("load", loaded);
        frame.removeAttribute("src");
        notify("disconnected");
    }
    return {
        getStatus: () => status,
        getDiagnostics: () => ({ ...diagnostics }),
        request,
        dispose,
    };
}
