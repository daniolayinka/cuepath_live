// Only pair audio that the browser identifies as belonging to the selected camera.
export function pairedCameraAudio(devices, videoId) {
    const camera = devices.find(device => device.kind === "videoinput" && device.deviceId === videoId);
    if (!camera?.groupId) return "";
    const matches = devices.filter(device => device.kind === "audioinput" &&
        device.groupId === camera.groupId && device.deviceId &&
        !["default", "communications"].includes(device.deviceId));
    return matches.length === 1 ? matches[0].deviceId : "";
}

export function createLiveInputCapture({
    limit,
    env = window,
    changed = () => {},
}) {
    if (!Number.isInteger(limit) || limit < 1)
        throw new Error("Set an explicitly tested live-input limit.");
    const entries = new Map();
    let live = null;
    let disposed = false;

    function notify() {
        changed(
            [...entries.values()].map(({ id, status, generation }) => ({
                id,
                status,
                generation,
            })),
        );
    }
    function stop(entry) {
        if (entry.stream && entry.ended)
            entry.stream
                .getVideoTracks()[0]
                ?.removeEventListener("ended", entry.ended);
        entry.stream?.getTracks().forEach((track) => track.stop());
        entry.stream = null;
        entry.ended = null;
    }
    async function prepareDevice(id, deviceId, audioDeviceId = "") {
        if (disposed) throw new Error("Live-input capture session has ended.");
        if (
            !id ||
            !deviceId ||
            ["default", "communications"].includes(deviceId) ||
            ["default", "communications"].includes(audioDeviceId)
        )
            throw new Error(
                "Choose a named source and a specific camera or capture card.",
            );
        let entry = entries.get(id);
        if (entry?.status === "ready" && entry.deviceId === deviceId && entry.audioDeviceId === audioDeviceId)
            return descriptor(entry);
        if (
            entry?.status === "ready" &&
            live?.id === id &&
            live.generation === entry.generation
        )
            throw new Error(
                "Currently Live. Stop or replace this source before reconnecting it.",
            );
        if (!entry && entries.size >= limit)
            throw new Error(
                "The configured prepared-input limit has been reached. Disconnect an inactive input first.",
            );
        if (entry) stop(entry);
        entry = {
            id,
            deviceId,
            audioDeviceId,
            generation: env.crypto.randomUUID(),
            status: "connecting",
            stream: null,
        };
        entries.set(id, entry);
        notify();
        let stream;
        try {
            const constraints = {
                video: {
                    deviceId: { exact: deviceId },
                    width: { ideal: 1280 },
                    height: { ideal: 720 },
                    frameRate: { ideal: 30 },
                },
                audio: audioDeviceId ? { deviceId: { exact: audioDeviceId }, echoCancellation: false, noiseSuppression: false, autoGainControl: false } : false,
            };
            try {
                stream = await env.navigator.mediaDevices.getUserMedia(constraints);
            } catch (error) {
                if (!audioDeviceId || disposed || entries.get(id) !== entry) throw error;
                stream = await env.navigator.mediaDevices.getUserMedia({ ...constraints, audio: false });
            }
            if (disposed || entries.get(id) !== entry) {
                stream.getTracks().forEach((track) => track.stop());
                return null;
            }
            const video = stream.getVideoTracks()[0];
            if (
                !video ||
                video.readyState !== "live" ||
                (!audioDeviceId && stream.getAudioTracks().length > 0)
            )
                throw new Error(
                    "The selected device did not supply the selected picture and audio tracks.",
                );
            entry.stream = stream;
            entry.ended = () => {
                stop(entry);
                entry.status = "interrupted";
                notify();
            };
            video.addEventListener("ended", entry.ended);
            entry.status = "ready";
            notify();
            return descriptor(entry);
        } catch (error) {
            stream?.getTracks().forEach((track) => track.stop());
            if (disposed || entries.get(id) !== entry) return null;
            entry.status =
                error.name === "NotAllowedError"
                    ? "permission-required"
                    : "error";
            notify();
            throw new Error(
                entry.status === "permission-required"
                    ? "Allow camera access for the selected source and retry."
                    : "The selected camera or capture card is unavailable. Reconnect it and retry.",
            );
        }
    }
    function descriptor(entry) {
        return {
            id: entry.id,
            generation: entry.generation,
            status: entry.status,
            stream: entry.stream,
        };
    }
    function commitLive(id, generation) {
        const entry = entries.get(id);
        if (
            !entry ||
            entry.generation !== generation ||
            entry.status !== "ready"
        )
            throw new Error(
                "The prepared input changed or is not ready. Preview it before taking it Live.",
            );
        live = { id, generation };
        notify();
    }
    function clearLive() {
        live = null;
        notify();
    }
    function getLive() {
        const entry = entries.get(live?.id);
        return entry?.generation === live?.generation &&
            entry?.status === "ready"
            ? descriptor(entry)
            : null;
    }
    function remove(id) {
        if (live?.id === id && entries.get(id)?.generation === live.generation)
            throw new Error(
                "Currently Live. Stop or replace this source before removing.",
            );
        const entry = entries.get(id);
        if (!entry) return;
        entries.delete(id);
        if (live?.id === id) live = null;
        stop(entry);
        notify();
    }
    function dispose() {
        disposed = true;
        live = null;
        for (const entry of entries.values()) stop(entry);
        entries.clear();
        notify();
    }
    return { prepareDevice, commitLive, clearLive, getLive, remove, dispose };
}
