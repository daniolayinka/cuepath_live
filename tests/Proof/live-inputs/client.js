import { createStudioAudio } from "/studio-audio.js";
import { createLiveInputCapture } from "/live-input-capture.js";
import { createVdoReceiver } from "/vdo-receiver.js";

// Disposable proof surface, never loaded by the production application.
const { Room, RoomEvent, Track } = window.LivekitClient;
const state = {};
const audio = createStudioAudio(state);
// Two is an explicit proof target, not a production capacity claim.
const inputs = createLiveInputCapture({ limit: 2 });
let vdo;
let camera,
    room,
    audioContext,
    preview,
    oscillator,
    analyser,
    measurement,
    silentMeasurement,
    clipOscillator,
    clip;
let selectedDevice, video, outputTrack, selectedVideoDevice;
const received = new Map();
let captureCalls = 0;
const acquire = navigator.mediaDevices.getUserMedia.bind(
    navigator.mediaDevices,
);
navigator.mediaDevices.getUserMedia = (...args) => {
    captureCalls++;
    return acquire(...args);
};
function wait(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}
async function measure(stream) {
    audioContext ||= new AudioContext();
    await audioContext.resume();
    measurement?.disconnect();
    analyser?.disconnect();
    silentMeasurement?.disconnect();
    analyser = audioContext.createAnalyser();
    analyser.fftSize = 4096;
    analyser.smoothingTimeConstant = 0;
    measurement = audioContext.createMediaStreamSource(stream);
    measurement.connect(analyser);
    silentMeasurement = audioContext.createGain();
    silentMeasurement.gain.value = 0;
    analyser.connect(silentMeasurement).connect(audioContext.destination);
    await wait(400);
    const wave = new Float32Array(analyser.fftSize);
    const spectrum = new Float32Array(analyser.frequencyBinCount);
    analyser.getFloatTimeDomainData(wave);
    analyser.getFloatFrequencyData(spectrum);
    let peak = 0;
    for (let i = 1; i < spectrum.length; i++)
        if (spectrum[i] > spectrum[peak]) peak = i;
    function amplitude(frequency) {
        const bin = Math.round(
            (frequency * analyser.fftSize) / audioContext.sampleRate,
        );
        return Math.pow(
            10,
            Math.max(...spectrum.slice(Math.max(0, bin - 1), bin + 2)) / 20,
        );
    }
    return {
        rms: Math.sqrt(
            wave.reduce((sum, value) => sum + value * value, 0) / wave.length,
        ),
        frequency: (peak * audioContext.sampleRate) / analyser.fftSize,
        mainAmplitude: amplitude(440),
        clipAmplitude: amplitude(660),
        previewAmplitude: amplitude(880),
    };
}
async function startMain() {
    // Permission is granted only to fake devices by the automated runner.
    const permission = await navigator.mediaDevices.getUserMedia({
        audio: true,
        video: false,
    });
    permission.getTracks().forEach((track) => track.stop());
    const devices = await navigator.mediaDevices.enumerateDevices();
    selectedDevice = devices.find(
        (device) =>
            device.kind === "audioinput" &&
            !["default", "communications"].includes(device.deviceId),
    );
    if (!selectedDevice)
        throw new Error("No explicit audio device in the proof browser");
    await audio.selectMain(selectedDevice.deviceId);
    audio.setProgrammeSource("main");
    await audio.selectMain(selectedDevice.deviceId);
    audioContext = new AudioContext();
    await audioContext.resume();
    oscillator = audioContext.createOscillator();
    oscillator.frequency.value = 880;
    preview = audioContext.createMediaStreamDestination();
    oscillator.connect(preview);
    oscillator.start();
    audio.setPreviewStream(preview.stream);
    return { main: state.mainStatus, captures: captureCalls };
}
async function localProof() {
    const result = { start: await startMain() };
    const programme = audio.getProgrammeStream();
    result.main = await measure(programme);
    const lease = audio.borrowMain();
    lease.release();
    result.afterRecognitionRelease = await measure(programme);
    result.recognitionCloneEnded =
        lease.stream.getAudioTracks()[0].readyState === "ended";
    await audio.listenTo("preview");
    result.previewListen = await measure(programme);
    audio.setProgrammeSource("none");
    result.noneWithPreviewListen = await measure(programme);
    audio.setProgrammeSource("main");
    audio.setProgrammeMuted(true);
    result.mutedWithPreviewListen = await measure(programme);
    const mutedLease = audio.borrowMain();
    result.transcriptionDuringMute = await measure(mutedLease.stream);
    mutedLease.release();
    await audio.listenTo("off");
    audio.setProgrammeMuted(false);
    result.unmutedListenOff = await measure(programme);
    audio.setProgrammeGain(0.5);
    result.halfGain = await measure(programme);
    audio.setProgrammeGain(1);
    clipOscillator = audioContext.createOscillator();
    clipOscillator.frequency.value = 660;
    const clipLevel = audioContext.createGain();
    clipLevel.gain.value = 0.2;
    clip = audioContext.createMediaStreamDestination();
    clipOscillator.connect(clipLevel).connect(clip);
    clipOscillator.start();
    await audio.setClipStream(clip.stream);
    result.preparedClip = await measure(programme);
    audio.setProgrammeSource("mix", { mainReduction: 0.25 });
    result.mix = await measure(programme);
    audio.setChannelMuted("main", true);
    result.onlyClip = await measure(programme);
    audio.setChannelMuted("main", false);
    audio.setChannelMuted("clip", true);
    result.onlyReducedMain = await measure(programme);
    audio.setChannelMuted("main", true);
    result.bothChannelsMuted = await measure(programme);
    const mixedLease = audio.borrowMain();
    result.transcriptionWithChannelsMuted = await measure(mixedLease.stream);
    mixedLease.release();
    audio.setChannelMuted("main", false);
    audio.setChannelMuted("clip", false);
    audio.setProgrammeSource("main");
    result.final = {
        mainStatus: state.mainStatus,
        programmeSource: state.programmeSource,
        programmeMuted: state.programmeMuted,
        programmeGain: state.programmeGain,
        programmeStatus: state.programmeStatus,
        listeningTo: state.listeningTo,
        captures: captureCalls,
    };
    return result;
}
async function nativeAudioProof() {
    const { createClipAudioPolicy } = await import("/clip-audio-policy.js");
    const policyState = {};
    const policy = createClipAudioPolicy(audio, policyState);
    const result = { events: [], stage: "initialising native clip" };
    window.nativeAudioProofState = result;
    const clipElement = new Audio("/native-clip.wav");
    clipElement.preload = "auto";
    const nativeSource = audioContext.createMediaElementSource(clipElement);
    const nativeGain = audioContext.createGain();
    nativeGain.gain.value = 0.8;
    const nativeStream = audioContext.createMediaStreamDestination();
    nativeSource.connect(nativeGain).connect(nativeStream);
    const playbackId = crypto.randomUUID();
    const event = (status) => {
        result.events.push(status);
        return policy.observe({ playbackId, status });
    };
    clipElement.onplaying = () => event("playing");
    clipElement.onpause = () => event("paused");
    clipElement.onended = () => event("ended");
    clipElement.onerror = () => event("unavailable");
    async function observed(status) {
        for (let attempt = 0; attempt < 100; attempt++) {
            if (policyState.clipPlayback === status) return;
            await wait(20);
        }
        result.expectedEvent = status;
        result.elementState = {
            currentTime: clipElement.currentTime,
            duration: clipElement.duration,
            paused: clipElement.paused,
            ready: clipElement.readyState,
            error: clipElement.error?.code ?? null,
        };
        throw new Error(`Native clip did not report ${status}`);
    }
    const programme = audio.getProgrammeStream();
    const transcription = audio.borrowMain();
    try {
        await audio.setClipStream(nativeStream.stream);
        result.main = await measure(programme);
        await audio.listenTo("preview");
        await policy.commitClip({ playbackId, audioEnabled: true });
        result.listenAfterTake = audio.getListeningTo();
        result.stage = "initial play";
        await clipElement.play();
        await observed("playing");
        result.playing = await measure(programme);
        clipElement.pause();
        await observed("paused");
        result.paused = await measure(programme);
        await clipElement.play();
        await observed("playing");
        result.resumed = await measure(programme);
        policy.setClipMuted(true);
        result.clipMuted = await measure(programme);
        policy.setMainMuted(true);
        result.bothMuted = await measure(programme);
        policy.setClipMuted(false);
        result.mainMuted = await measure(programme);
        result.transcriptionDuringMainMute = await measure(
            transcription.stream,
        );
        clipElement.pause();
        await observed("paused");
        result.pausedWithExplicitMainMute = await measure(programme);
        policy.setMainMuted(false);
        await clipElement.play();
        await observed("playing");
        policy.restoreMain();
        result.manualRestore = await measure(programme);
        result.stage = "native end event";
        clipElement.currentTime = clipElement.duration - 0.05;
        await observed("ended");
        result.ended = await measure(programme);
        result.stage = "native failure event";
        clipElement.src = "/missing-native-clip.wav";
        clipElement.load();
        await observed("unavailable");
        result.failed = await measure(programme);
        result.staleEventAccepted = policy.observe({
            playbackId: "old-clip",
            status: "playing",
        });
        result.final = {
            ...policyState,
            captures: captureCalls,
            transcriptionTrack:
                transcription.stream.getAudioTracks()[0].readyState,
        };
        return result;
    } finally {
        clipElement.onplaying =
            clipElement.onpause =
            clipElement.onended =
            clipElement.onerror =
                null;
        clipElement.pause();
        policy.clearClip();
        transcription.release();
        nativeSource.disconnect();
        nativeGain.disconnect();
        nativeStream.stream.getTracks().forEach((track) => track.stop());
        await audio.setClipStream(clip.stream);
    }
}
async function publish(credentials) {
    if (state.mainStatus !== "ready") await startMain();
    const devices = await navigator.mediaDevices.enumerateDevices();
    const device = devices.find((item) => item.kind === "videoinput");
    if (!device) throw new Error("No proof camera");
    selectedVideoDevice = device.deviceId;
    const prepared = await inputs.prepareDevice("A", selectedVideoDevice);
    inputs.commitLive(prepared.id, prepared.generation);
    camera = prepared.stream;
    room = new Room();
    await room.connect(credentials.url, credentials.token, {
        autoSubscribe: false,
    });
    await room.localParticipant.publishTrack(camera.getVideoTracks()[0], {
        name: "proof-camera",
        source: Track.Source.Camera,
    });
    await room.localParticipant.publishTrack(
        audio.getProgrammeStream().getAudioTracks()[0],
        {
            name: "proof-programme-audio",
            source: Track.Source.Microphone,
        },
    );
    return {
        main: state.mainStatus,
        video: camera.getVideoTracks()[0].readyState,
    };
}
async function subscribe(credentials) {
    room = new Room({ adaptiveStream: false });
    room.on(RoomEvent.TrackSubscribed, (track, publication) => {
        received.set(publication.trackName, track);
        if (track.kind === Track.Kind.Video) {
            video = track.attach();
            video.muted = true;
            video.playsInline = true;
            document.querySelector("#picture").append(video);
            video.play();
        } else {
            outputTrack = track;
            const element = track.attach();
            element.volume = 0;
            element.autoplay = true;
            document.body.append(element);
            element.play();
        }
    });
    room.on(RoomEvent.TrackUnsubscribed, (track, publication) => {
        received.delete(publication.trackName);
        track.detach().forEach((element) => element.remove());
    });
    await room.connect(credentials.url, credentials.token, {
        autoSubscribe: true,
    });
    await room.startAudio();
    return { connected: room.state, captures: captureCalls };
}
async function receivedState() {
    const metrics = outputTrack
        ? await measure(new MediaStream([outputTrack.mediaStreamTrack]))
        : null;
    const frames = video?.getVideoPlaybackQuality?.().totalVideoFrames || 0;
    return {
        tracks: [...received.keys()],
        frames,
        audio: metrics,
        captures: captureCalls,
        connection: room?.state,
        audioTrack: outputTrack
            ? {
                  enabled: outputTrack.mediaStreamTrack.enabled,
                  state: outputTrack.mediaStreamTrack.readyState,
                  muted: outputTrack.mediaStreamTrack.muted,
              }
            : null,
        videoState: video
            ? {
                  ready: video.readyState,
                  paused: video.paused,
                  width: video.videoWidth,
                  height: video.videoHeight,
              }
            : null,
    };
}
async function close() {
    vdo?.dispose();
    await room?.disconnect();
    camera?.getTracks().forEach((track) => track.stop());
    inputs.dispose();
    oscillator?.stop();
    clipOscillator?.stop();
    await audio.dispose();
    await audioContext?.close();
}
window.proof = {
    nativeAudioProof,
    localProof,
    publish,
    subscribe,
    receivedState,
    close,
    setMuted: (value) => audio.setProgrammeMuted(value),
    setChannelMuted: (channel, value) => audio.setChannelMuted(channel, value),
    mixClip: () => audio.setProgrammeSource("mix", { mainReduction: 0.25 }),
    inactiveRemoval: async () => {
        const b = await inputs.prepareDevice("B", selectedVideoDevice);
        inputs.remove("B");
        let protection = false;
        try {
            inputs.remove("A");
        } catch {
            protection = true;
        }
        return {
            liveId: inputs.getLive()?.id,
            activeTrack: camera.getVideoTracks()[0].readyState,
            inactiveTrack: b.stream.getVideoTracks()[0].readyState,
            activeProtected: protection,
            main: state.mainStatus,
        };
    },
    listenTo: (value) => audio.listenTo(value),
    getState: () => ({ ...state, captures: captureCalls }),
    vdoStart: (url) => {
        const frame = document.createElement("iframe");
        frame.id = "vdo-proof";
        frame.width = "640";
        frame.height = "360";
        document.body.append(frame);
        vdo = createVdoReceiver(frame, url);
        return { status: vdo.getStatus(), capturePermission: frame.allow };
    },
    vdoState: () => ({
        status: vdo?.getStatus(),
        captures: captureCalls,
        diagnostics: vdo?.getDiagnostics(),
    }),
};
