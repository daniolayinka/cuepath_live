<script setup>
// Dedicated worker-only surface. It never captures an organiser's desktop or operator interface.
import { ref, watch, onMounted, onBeforeUnmount, nextTick } from "vue";
import { Head } from "@inertiajs/vue3";
import { Room, RoomEvent, Track } from "livekit-client";
import GraphicStage from "../Components/GraphicStage.vue";
const props = defineProps({
    meetingId: Number,
    kind: String,
    credentials: Object,
    stateUrl: String,
    audioEndpoint: String,
    pictureEndpoint: String,
});
const started = ref(false);
const programmeOverride = ref(null);
const programme = ref(null),
    selection = ref(null),
    container = ref(null),
    feedContainer = ref(null);
let sourceRoom,
    publisher,
    stream,
    poll,
    leaseTimer,
    lastLease = Date.now(),
    closed = false;
const attached = new Set();
function detach() {
    for (const el of attached) el.remove();
    attached.clear();
}
function attachSelected() {
    detach();
    if (!sourceRoom) return;
    for (const participant of sourceRoom.remoteParticipants.values()) {
        const allowed =
            props.kind === "feed"
                ? participant.identity === selection.value?.identity
                : true;
        if (!allowed) continue;
        for (const publication of participant.trackPublications.values()) {
            if (!publication.track) continue;
            const track = publication.track;
            // The minus surface shares picture but never attaches contributor audio.
            if (props.kind === "minus" && track.kind === Track.Kind.Audio)
                continue;
            const element = track.attach();
            element.autoplay = true;
            if (track.kind === Track.Kind.Video) {
                element.playsInline = true;
                element.muted = true;
            }
            (props.kind === "feed"
                ? container.value
                : feedContainer.value
            )?.append(element);
            attached.add(element);
            applyAudio();
        }
    }
}
function applyAudio() {
    if (props.kind === "feed") return;
    for (const el of attached)
        if (el.tagName === "AUDIO") {
            el.muted = !!programme.value?.audio?.programme_muted;
            el.volume = programme.value?.audio?.programme_gain ?? 1;
        }
}
watch(() => programme.value?.audio, applyAudio, { deep: true });
async function refresh() {
    if (props.kind === "feed") return;
    const response = await fetch(props.stateUrl, {
        cache: "no-store",
        headers: { Accept: "application/json" },
    });
    if (!response.ok) throw new Error("Programme access ended");
    const nextProgramme = (await response.json()).programme;
    if (
        programmeOverride.value &&
        nextProgramme.revision <= programmeOverride.value.revision
    )
        return;
    programmeOverride.value = null;
    programme.value = nextProgramme;
}
async function stop(reason = "Compositor stopped") {
    if (closed) return;
    closed = true;
    window.connectRendererStopReason = String(reason);
    detach();
    stream?.getTracks().forEach((track) => track.stop());
    await publisher?.disconnect();
    await sourceRoom?.disconnect();
}
async function begin() {
    started.value = true;
    await nextTick();
    const context = new AudioContext();
    await context.resume();
    const oscillator = context.createOscillator(),
        gain = context.createGain();
    gain.gain.value = 0;
    oscillator.connect(gain).connect(context.destination);
    oscillator.start();
    stream = await navigator.mediaDevices.getDisplayMedia({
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
    if (!stream.getVideoTracks().length || !stream.getAudioTracks().length)
        throw new Error(
            "The compositor requires tab video and isolated tab audio capture.",
        );
    if (stream.getVideoTracks()[0].getSettings().displaySurface !== "browser")
        throw new Error("Only the dedicated compositor tab may be captured.");
    await refresh();
    sourceRoom = new Room();
    sourceRoom.on(RoomEvent.TrackSubscribed, attachSelected);
    sourceRoom.on(RoomEvent.TrackUnsubscribed, attachSelected);
    sourceRoom.on(RoomEvent.Disconnected, (reason) =>
        stop(`Contribution input disconnected (${reason})`),
    );
    await sourceRoom.connect(
        props.credentials.url,
        props.credentials.subscribe,
        { autoSubscribe: true },
    );
    await sourceRoom.startAudio();
    publisher = new Room();
    await publisher.connect(props.credentials.url, props.credentials.publish, {
        autoSubscribe: false,
    });
    for (const track of stream.getTracks())
        await publisher.localParticipant.publishTrack(track, {
            name: `${props.kind}-${track.kind}`,
            simulcast: false,
            dtx: false,
            videoEncoding: { maxBitrate: 1500000, maxFramerate: 15 },
            source:
                track.kind === "video"
                    ? Track.Source.ScreenShare
                    : Track.Source.ScreenShareAudio,
        });
    async function progressing() {
        for (let attempt = 0; attempt < 30; attempt++) {
            const reports = await Promise.all(
                [...publisher.localParticipant.trackPublications.values()].map(
                    async (pub) => pub.track?.getRTCStatsReport?.(),
                ),
            );
            if (
                reports.filter(Boolean).length >= 2 &&
                reports.every((report) => {
                    let sent = false;
                    report?.forEach((stat) => {
                        if (stat.type === "outbound-rtp" && stat.bytesSent > 0)
                            sent = true;
                    });
                    return sent;
                })
            )
                return true;
            await new Promise((resolve) => setTimeout(resolve, 100));
        }
        throw new Error("Compositor output has not begun transmitting.");
    }
    await progressing();
    lastLease = Date.now();
    window.connectRenderer = {
        touch() {
            if (closed)
                throw new Error(
                    window.connectRendererStopReason ||
                        "Compositor is no longer publishing",
                );
            lastLease = Date.now();
        },
        async apply(value, nextProgramme = null) {
            if (closed) throw new Error("Compositor lease expired");
            if (nextProgramme) {
                programmeOverride.value = nextProgramme;
                programme.value = nextProgramme;
            } else if (!value) {
                programmeOverride.value = null;
                await refresh();
            }
            selection.value = value;
            attachSelected();
            await nextTick();
            await new Promise((resolve) =>
                requestAnimationFrame(() => requestAnimationFrame(resolve)),
            );
            await progressing();
            return { output_ready: true };
        },
        stop,
    };
    poll = setInterval(
        () =>
            refresh().catch((error) =>
                stop(`Programme state unavailable: ${error.message}`),
            ),
        1000,
    );
    leaseTimer = setInterval(() => {
        if (Date.now() - lastLease > 8000) stop("Media worker lease expired");
    }, 1000);
}
function start() {
    begin().catch((error) => {
        window.connectRendererError = error.message;
        stop();
    });
}
onBeforeUnmount(() => {
    clearInterval(poll);
    clearInterval(leaseTimer);
    stop();
    delete window.connectRenderer;
});
</script>
<template>
    <main class="connect-compositor">
        <button
            v-if="!started"
            @click="start"
            style="position: absolute; z-index: 20"
        >
            Start compositor</button
        ><Head :title="`CuePath compositor ${meetingId} ${kind}`" />
        <template v-if="kind === 'feed'"
            ><div ref="container" class="render-media"></div>
            <div
                v-if="selection && !selection.camera"
                class="render-audio-card"
            >
                {{ selection.name }}<small>Community contribution</small>
            </div></template
        >
        <template v-else
            ><GraphicStage
                :snapshot="programme?.snapshot"
                :ticker="programme?.ticker"
                :audio="programme?.audio"
                :main-audio-endpoint="audioEndpoint"
                :live-picture-endpoint="pictureEndpoint"
                :background="programme?.background"
                :quiet="false"
                :revision="programme?.revision"
                :fade="programme?.fade_ms"
                :reduced="programme?.reduced_motion"
                output />
            <div
                v-show="selection"
                ref="feedContainer"
                class="render-feed"
            ></div>
            <div v-if="selection" class="render-graphics">
                <GraphicStage
                    :snapshot="programme?.snapshot"
                    :ticker="programme?.ticker"
                    :quiet="true"
                    :revision="programme?.revision"
                    :reduced="programme?.reduced_motion"
                    output
                /></div
        ></template>
    </main>
</template>
<style>
.connect-compositor {
    position: fixed;
    inset: 0;
    background: #0b1424;
    color: #fff;
    overflow: hidden;
}
.connect-compositor .graphic-stage {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    aspect-ratio: auto;
}
.render-media,
.render-feed,
.render-graphics {
    position: absolute;
    inset: 0;
}
.render-media video,
.render-feed video {
    width: 100%;
    height: 100%;
    object-fit: contain;
}
.render-media audio,
.render-feed audio {
    display: none;
}
.render-audio-card {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    font: 600 64px system-ui;
    background: #112347;
}
.render-audio-card small {
    font: 24px system-ui;
    margin-top: 24px;
    color: #b9c79b;
}
.render-graphics .graphic-stage {
    background: transparent;
}
</style>
