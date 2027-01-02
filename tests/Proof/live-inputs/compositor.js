import { createApp, h, ref } from "vue";
import Graphic from "../../../resources/js/Components/Graphic.vue";
import { createVdoReceiver } from "../../../resources/js/lib/vdo-receiver.js";

// Disposable clean composition proof. This is not a production render route.
const { Room, RoomEvent, Track } = window.LivekitClient;
const picture = ref("local");
const snapshot = ref({
    kind: "lower_third",
    name: "CuePath Programme",
    subtitle: "Existing graphics over live picture",
    layout: "lower",
    template: "plain",
    background: "#123456",
    foreground: "#ffffff",
    accent: "#9db202",
    font_size: 80,
});
let inputContainer, remoteFrame, inputRoom, outputRoom, capture, receiver;
let audioContext,
    silentTone,
    options,
    started = false,
    startError = "",
    startStep = "idle";
let remoteVideo,
    audioElement,
    rawCaptures = 0;
const acquire = navigator.mediaDevices.getUserMedia.bind(
    navigator.mediaDevices,
);
navigator.mediaDevices.getUserMedia = (...args) => {
    rawCaptures++;
    return acquire(...args);
};
createApp({
    setup() {
        return () =>
            h("div", { class: "canvas" }, [
                h("div", {
                    class: "proof-picture",
                    style: {
                        visibility:
                            picture.value === "local" ? "visible" : "hidden",
                    },
                    ref: (element) => {
                        inputContainer = element;
                    },
                }),
                h("iframe", {
                    class: "proof-picture",
                    id: "remote-picture",
                    style: {
                        visibility:
                            picture.value === "vdo" ? "visible" : "hidden",
                    },
                    ref: (element) => {
                        remoteFrame = element;
                    },
                }),
                h(Graphic, { snapshot: snapshot.value }),
            ]);
    },
}).mount("#stage");

async function begin({ source, destination }) {
    startStep = "opening isolated audio";
    audioContext = new AudioContext();
    await audioContext.resume();
    silentTone = audioContext.createOscillator();
    const silence = audioContext.createGain();
    silence.gain.value = 0;
    silentTone.connect(silence).connect(audioContext.destination);
    silentTone.start();
    startStep = "capturing dedicated tab";
    capture = await navigator.mediaDevices.getDisplayMedia({
        video: {
            frameRate: { ideal: 15, max: 15 },
            width: window.innerWidth,
            height: window.innerHeight,
            displaySurface: "browser",
        },
        audio: {
            suppressLocalAudioPlayback: true,
            restrictOwnAudio: false,
            echoCancellation: false,
        },
        preferCurrentTab: true,
        selfBrowserSurface: "include",
        systemAudio: "exclude",
    });
    if (
        capture.getVideoTracks()[0]?.getSettings().displaySurface !==
            "browser" ||
        !capture.getAudioTracks().length
    )
        throw new Error(
            "The dedicated proof tab must supply isolated video and audio.",
        );
    startStep = "subscribing to source";
    inputRoom = new Room({ adaptiveStream: false });
    inputRoom.on(RoomEvent.TrackSubscribed, (track) => {
        const element = track.attach();
        element.autoplay = true;
        if (track.kind === Track.Kind.Video) {
            element.muted = true;
            element.playsInline = true;
            remoteVideo = element;
            inputContainer.append(element);
        } else {
            audioElement = element;
            document.body.append(element);
        }
        element.play();
    });
    inputRoom.on(RoomEvent.TrackUnsubscribed, (track) =>
        track.detach().forEach((element) => element.remove()),
    );
    await inputRoom.connect(source.url, source.token, { autoSubscribe: true });
    await inputRoom.startAudio();
    startStep = "publishing composition";
    outputRoom = new Room();
    await outputRoom.connect(destination.url, destination.token, {
        autoSubscribe: false,
    });
    for (const track of capture.getTracks())
        await outputRoom.localParticipant.publishTrack(track, {
            name:
                track.kind === "video"
                    ? "proof-camera"
                    : "proof-programme-audio",
            source:
                track.kind === "video"
                    ? Track.Source.ScreenShare
                    : Track.Source.ScreenShareAudio,
        });
    started = true;
    return state();
}
function state() {
    return {
        started,
        startError,
        startStep,
        picture: picture.value,
        cameraFrames:
            remoteVideo?.getVideoPlaybackQuality?.().totalVideoFrames || 0,
        cameraWidth: remoteVideo?.videoWidth || 0,
        inputAudioReady: audioElement?.readyState || 0,
        remoteStatus: receiver?.getStatus() || "not-connected",
        captureSurface: capture?.getVideoTracks()[0]?.getSettings()
            .displaySurface,
        rawDeviceCaptures: rawCaptures,
        graphicsText: snapshot.value.name,
    };
}
window.programmeProof = {
    configure: (value) => {
        options = value;
    },
    begin,
    state,
    prepareRemote: (url) => {
        receiver?.dispose();
        receiver = createVdoReceiver(remoteFrame, url);
    },
    takeRemote: () => {
        if (receiver?.getStatus() !== "ready")
            throw new Error("Remote picture is not ready for a take.");
        picture.value = "vdo";
    },
    takeLocal: () => {
        picture.value = "local";
    },
    changeText: () => {
        snapshot.value = {
            ...snapshot.value,
            name: "Next text without interrupting picture",
        };
    },
    close: async () => {
        receiver?.dispose();
        await inputRoom?.disconnect();
        await outputRoom?.disconnect();
        capture?.getTracks().forEach((track) => track.stop());
        silentTone?.stop();
        await audioContext?.close();
    },
};
document.querySelector("#begin").addEventListener("click", (event) => {
    event.currentTarget.remove();
    begin(options).catch((error) => {
        startError = `${error.name}: dedicated compositor could not start`;
    });
});
