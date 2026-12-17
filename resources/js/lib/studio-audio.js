// One owner captures Main; Programme, recognition and local listening branch
// from it. Clip take/pause/end policy belongs to the production controller;
// the mixer accepts only explicit routes and an explicit Main reduction.
export function createStudioAudio(state, env = window) {
    Object.assign(state, {
        mainStatus: "idle",
        mainDeviceId: "",
        mainProcessing: "mixer",
        mainLabel: "",
        error: "",
        programmeSource: "none",
        programmeMuted: false,
        programmeGain: 1,
        programmeStatus: "silent",
        mainMuted: false,
        clipMuted: false,
        mainGain: 1,
        clipGain: 1,
        mainReduction: 1,
        clipStatus: "idle",
        listeningTo: "off",
        listenGain: 1,
        mainLevel: 0,
        clipLevel: 0,
        programmeLevel: 0,
    });
    let context, programme, programmeGain, mainMeter, programmeMeter;
    let mainChannel, clipChannel, clipMeter, clipSource, clipStream, clipEnded;
    let listenGain, listenSource, stream, mainSource, previewStream;
    let meterTimer,
        ended,
        generation = 0,
        listenGeneration = 0,
        clipGeneration = 0,
        disposed = false;
    const borrowers = new Set();

    function updateProgramme() {
        const ready = state.mainStatus === "ready";
        const mixed = state.programmeSource === "mix";
        const mainActive =
            ["main", "mix"].includes(state.programmeSource) &&
            ready &&
            !state.mainMuted;
        const clipActive =
            mixed && state.clipStatus === "ready" && !state.clipMuted;
        if (mainChannel)
            mainChannel.gain.value = mainActive
                ? state.mainGain * (mixed ? state.mainReduction : 1)
                : 0;
        if (clipChannel)
            clipChannel.gain.value = clipActive ? state.clipGain : 0;
        if (programmeGain)
            programmeGain.gain.value = state.programmeMuted
                ? 0
                : state.programmeGain;
        state.programmeStatus =
            state.programmeSource === "none"
                ? "silent"
                : !ready || (mixed && state.clipStatus !== "ready")
                  ? "unavailable"
                  : state.programmeMuted || (!mainActive && !clipActive)
                    ? "muted"
                    : "active";
    }
    function meter(node) {
        const values = new Float32Array(node.fftSize);
        node.getFloatTimeDomainData(values);
        return Math.min(
            1,
            Math.sqrt(
                values.reduce((sum, value) => sum + value * value, 0) /
                    values.length,
            ),
        );
    }
    async function openContext() {
        if (disposed) throw new Error("Audio session has ended.");
        if (!context) {
            context = new env.AudioContext();
            programme = context.createMediaStreamDestination();
            programmeGain = context.createGain();
            programmeGain.gain.value = 0;
            programmeGain.connect(programme);
            mainMeter = context.createAnalyser();
            clipMeter = context.createAnalyser();
            programmeMeter = context.createAnalyser();
            mainMeter.fftSize =
                clipMeter.fftSize =
                programmeMeter.fftSize =
                    512;
            mainChannel = context.createGain();
            clipChannel = context.createGain();
            mainChannel.gain.value = clipChannel.gain.value = 0;
            mainChannel.connect(programmeGain);
            clipChannel.connect(programmeGain);
            programmeGain.connect(programmeMeter);
            listenGain = context.createGain();
            listenGain.gain.value = state.listenGain;
            listenGain.connect(context.destination);
            meterTimer = env.setInterval(() => {
                state.mainLevel =
                    state.mainStatus === "ready" ? meter(mainMeter) : 0;
                state.programmeLevel = meter(programmeMeter);
                state.clipLevel =
                    state.clipStatus === "ready" ? meter(clipMeter) : 0;
            }, 100);
        }
        await context.resume();
        return context;
    }
    function disconnectListen() {
        listenSource?.disconnect();
        listenSource = null;
    }
    function routeListen() {
        disconnectListen();
        if (!context) return;
        const selected =
            state.listeningTo === "main"
                ? stream
                : state.listeningTo === "preview"
                  ? previewStream
                  : state.listeningTo === "programme"
                    ? programme.stream
                    : null;
        if (
            selected
                ?.getAudioTracks()
                .some((track) => track.readyState === "live")
        ) {
            listenSource = context.createMediaStreamSource(selected);
            listenSource.connect(listenGain);
        }
    }
    function releaseMain() {
        if (stream && ended)
            stream.getAudioTracks()[0]?.removeEventListener("ended", ended);
        ended = null;
        mainSource?.disconnect();
        mainSource = null;
        stream?.getTracks().forEach((track) => track.stop());
        stream = null;
        for (const release of [...borrowers]) release(true);
        state.mainLevel = 0;
        state.mainLabel = "";
        routeListen();
    }
    async function selectMain(deviceId, processing = "mixer") {
        if (disposed) throw new Error("Audio session has ended.");
        if (!deviceId || ["default", "communications"].includes(deviceId))
            throw new Error(
                "Choose a specific sound card or microphone; automatic device fallback is disabled.",
            );
        if (!["mixer", "microphone"].includes(processing))
            throw new Error("Choose mixer or microphone processing.");
        if (
            state.mainDeviceId === deviceId &&
            state.mainProcessing === processing &&
            state.mainStatus === "ready"
        )
            return;
        const current = ++generation;
        releaseMain();
        state.mainDeviceId = deviceId;
        state.mainProcessing = processing;
        state.mainStatus = "connecting";
        state.error = "";
        updateProgramme();
        let obtained;
        try {
            await openContext();
            if (current !== generation || disposed) return;
            obtained = await env.navigator.mediaDevices.getUserMedia({
                video: false,
                audio: {
                    deviceId: { exact: deviceId },
                    channelCount: { ideal: 2 },
                    echoCancellation: { ideal: processing !== "mixer" },
                    noiseSuppression: { ideal: processing !== "mixer" },
                    autoGainControl: { ideal: processing !== "mixer" },
                },
            });
            if (current !== generation || disposed) {
                obtained.getTracks().forEach((track) => track.stop());
                return;
            }
            const track = obtained.getAudioTracks()[0];
            if (!track || track.readyState !== "live")
                throw new Error(
                    "The chosen input did not supply a live audio track.",
                );
            stream = obtained;
            mainSource = context.createMediaStreamSource(stream);
            mainSource.connect(mainMeter);
            mainSource.connect(mainChannel);
            ended = () => {
                ++generation;
                state.mainStatus = "unavailable";
                state.error =
                    "Main input disconnected. Reconnect the selected device and retry.";
                releaseMain();
                updateProgramme();
            };
            track.addEventListener("ended", ended);
            state.mainLabel = track.label;
            state.mainStatus = "ready";
            updateProgramme();
            routeListen();
        } catch (error) {
            if (current !== generation || disposed) return;
            obtained?.getTracks().forEach((track) => track.stop());
            releaseMain();
            state.mainStatus = "unavailable";
            state.error =
                error.name === "NotAllowedError"
                    ? "Main input permission is required. Allow microphone access and retry."
                    : "The selected Main input is unavailable. Reconnect it and retry.";
            updateProgramme();
            throw new Error(state.error);
        }
    }
    function setProgrammeSource(source, options = {}) {
        if (!["main", "mix", "none"].includes(source))
            throw new Error("Choose Main, Main with clip audio, or None.");
        if (source === "mix") {
            const reduction = level(options.mainReduction);
            if (reduction >= 1 && options.restoreMain !== true)
                throw new Error(
                    "Reduce Main below its normal level when taking clip audio Live.",
                );
            state.mainReduction = reduction;
        }
        state.programmeSource = source;
        updateProgramme();
    }
    async function setClipStream(value) {
        const current = ++clipGeneration;
        if (value) await openContext();
        if (current !== clipGeneration || disposed) return;
        if (clipStream && clipEnded)
            clipStream
                .getAudioTracks()[0]
                ?.removeEventListener("ended", clipEnded);
        clipEnded = null;
        clipSource?.disconnect();
        clipSource = null;
        clipStream = value;
        state.clipStatus = value
            ?.getAudioTracks()
            .some((track) => track.readyState === "live")
            ? "ready"
            : "idle";
        if (state.clipStatus === "ready") {
            clipSource = context.createMediaStreamSource(value);
            clipSource.connect(clipChannel);
            clipSource.connect(clipMeter);
            clipEnded = () => {
                state.clipStatus = "unavailable";
                state.clipLevel = 0;
                updateProgramme();
            };
            value.getAudioTracks()[0].addEventListener("ended", clipEnded);
        }
        updateProgramme();
    }
    function setChannelMuted(channel, value) {
        if (!["main", "clip"].includes(channel) || typeof value !== "boolean")
            throw new Error("Choose Main or clip and an explicit mute state.");
        state[`${channel}Muted`] = value;
        updateProgramme();
    }
    function setChannelGain(channel, value) {
        if (!["main", "clip"].includes(channel))
            throw new Error("Choose Main or clip.");
        state[`${channel}Gain`] = level(value);
        updateProgramme();
    }
    function level(value) {
        if (
            typeof value !== "number" ||
            !Number.isFinite(value) ||
            value < 0 ||
            value > 1
        )
            throw new Error("Audio level must be between zero and one.");
        return value;
    }
    function setProgrammeGain(value) {
        state.programmeGain = level(value);
        updateProgramme();
    }
    function setProgrammeMuted(value) {
        if (typeof value !== "boolean")
            throw new Error("Choose an explicit Programme mute state.");
        state.programmeMuted = value;
        updateProgramme();
    }
    async function listenTo(source) {
        if (!["main", "preview", "programme", "off"].includes(source))
            throw new Error(
                "Choose Main, Preview, Programme or Off for listening.",
            );
        const current = ++listenGeneration;
        if (source !== "off") await openContext();
        if (current !== listenGeneration || disposed) return;
        state.listeningTo = source;
        routeListen();
    }
    function setListenGain(value) {
        state.listenGain = level(value);
        if (listenGain) listenGain.gain.value = value;
    }
    async function setListenOutput(deviceId) {
        await openContext();
        if (typeof context.setSinkId === "function")
            await context.setSinkId(deviceId || "");
        else if (deviceId)
            throw new Error(
                "This browser cannot choose a monitoring speaker. Use the system output device.",
            );
    }
    function setPreviewStream(value) {
        previewStream = value;
        // Preview never connects to programmeGain. Ownership stays with its player.
        routeListen();
    }
    function borrowMain() {
        if (!stream || state.mainStatus !== "ready")
            throw new Error(
                "Connect Main input before starting transcription.",
            );
        const track = stream.getAudioTracks()[0].clone();
        const borrowed = new env.MediaStream([track]);
        const controller = new env.AbortController();
        let released = false;
        const release = (unavailable = false) => {
            if (released) return;
            released = true;
            if (unavailable) controller.abort();
            track.stop();
            borrowers.delete(release);
        };
        borrowers.add(release);
        return { stream: borrowed, release, signal: controller.signal };
    }
    function stopMain() {
        ++generation;
        state.mainStatus = "idle";
        releaseMain();
        updateProgramme();
    }
    async function dispose() {
        disposed = true;
        ++listenGeneration;
        ++clipGeneration;
        stopMain();
        disconnectListen();
        previewStream = null;
        clipSource?.disconnect();
        clipSource = null;
        if (clipStream && clipEnded)
            clipStream
                .getAudioTracks()[0]
                ?.removeEventListener("ended", clipEnded);
        clipEnded = null;
        clipStream = null;
        env.clearInterval(meterTimer);
        programme?.stream.getTracks().forEach((track) => track.stop());
        await context?.close();
        context = null;
        state.listeningTo = "off";
    }
    return {
        selectMain,
        stopMain,
        borrowMain,
        setProgrammeSource,
        setClipStream,
        setChannelMuted,
        setChannelGain,
        setProgrammeGain,
        setProgrammeMuted,
        listenTo,
        setListenGain,
        setListenOutput,
        setPreviewStream,
        getProgrammeStream: () => programme?.stream ?? null,
        getListeningTo: () => state.listeningTo,
        dispose,
    };
}
