<script setup>
import { computed, ref, watch, onBeforeUnmount } from "vue";
import { api } from "../lib/api";
const props = defineProps({
    endpoint: String,
    audience: Boolean,
    recordingFeed: Function,
    background: Object,
    quiet: { type: Boolean, default: true },
    clockOffset: { type: Number, default: 0 },
});
const audio = ref(null), video = ref(null),
    status = ref("Connecting live picture…"),
    audioBlocked = ref(false);
let attachedAudio, attachedVideo, room,
    generation = 0,
    expiry,
    retry,
    holdTimer,
    frameCallback;
const still = ref(null);
const holding = ref(false);
function holdFrame() {
    const source = video.value;
    if (!source?.videoWidth || source.readyState < 2 || !still.value) return;
    still.value.width = Math.min(1280, source.videoWidth);
    still.value.height = Math.round(
        (still.value.width * source.videoHeight) / source.videoWidth,
    );
    still.value
        .getContext("2d")
        .drawImage(source, 0, 0, still.value.width, still.value.height);
    holding.value = true;
    clearTimeout(holdTimer);
    holdTimer = setTimeout(() => {
        holding.value = false;
    }, 2000);
}
function pictureReady() {
    if (
        !room ||
        props.background?.status !== "live" ||
        !video.value?.srcObject?.getVideoTracks().length
    )
        return;
    holding.value = false;
    clearTimeout(holdTimer);
    status.value = "";
}
function stop() {
    generation++;
    if (frameCallback != null)
        video.value?.cancelVideoFrameCallback?.(frameCallback);
    frameCallback = null;
    clearTimeout(expiry);
    clearTimeout(retry);
    const old = room;
    room = null;
    if (video.value) attachedVideo?.detach(video.value);
    attachedVideo = null;
    attachedAudio?.detach(audio.value);
    attachedAudio = null;
    props.recordingFeed?.(null);
    old?.disconnect();
    if (video.value) video.value.srcObject = null;
}
const silent = computed(() => props.quiet || !!props.background?.muted || !!props.background?.source_audio_muted);
function sound() {
    if (!audio.value) return;
    const volume = props.background?.volume ?? 1;
    props.recordingFeed?.(silent.value ? null : attachedAudio?.mediaStreamTrack, volume);
    if (props.audience && !props.recordingFeed) {
        attachedAudio?.setVolume(silent.value ? 0 : volume);
        return;
    }
    audio.value.volume = volume;
    audio.value.muted = silent.value || !!props.recordingFeed;
    if (attachedAudio && !audio.value.muted)
        audio.value
            .play()
            .then(() => (audioBlocked.value = false))
            .catch(() => (audioBlocked.value = true));
}
watch(
    () => [silent.value, props.background?.volume],
    sound,
);
function arm() {
    clearTimeout(expiry);
    if (props.background?.expires_at)
        expiry = setTimeout(
            () => {
                holdFrame();
                stop();
                status.value = "Live source disconnected";
            },
            Math.max(
                0,
                props.background.expires_at - Date.now() - props.clockOffset,
            ),
        );
}
async function connect() {
    holdFrame();
    stop();
    if (!props.endpoint || props.background?.status !== "live") {
        status.value =
            "Live source interrupted · waiting for the selected source";
        return;
    }
    const current = generation;
    arm();
    status.value = "Connecting live picture…";
    try {
        const credentials = await api(props.endpoint);
        const { Room, RoomEvent, Track } = await import("livekit-client");
        if (current !== generation) return;
        const next = new Room({ adaptiveStream: true, webAudioMix: props.audience && !props.recordingFeed });
        room = next;
        next.on(RoomEvent.TrackSubscribed, (track, pub, participant) => {
            if (
                current !== generation ||
                ![Track.Kind.Video, Track.Kind.Audio].includes(track.kind) ||
                participant.identity !== credentials.identity
            )
                return;
            if (track.kind === Track.Kind.Video) {
                attachedVideo?.detach(video.value);
                attachedVideo = track;
                track.attach(video.value);
            } else {
                attachedAudio?.detach(audio.value);
                attachedAudio = track;
                if (props.audience && !props.recordingFeed) sound();
                track.attach(audio.value);
            }
            sound();
            video.value.play().catch(() => {});
            if (
                track.kind === Track.Kind.Video &&
                video.value.requestVideoFrameCallback
            ) {
                frameCallback = video.value.requestVideoFrameCallback(() => {
                    if (current === generation) pictureReady();
                });
            }
        });
        next.on(RoomEvent.TrackUnsubscribed, (track) => {
            if (current !== generation) return;
            if (track.kind === Track.Kind.Audio) {
                if (attachedAudio === track) {
                    track.detach(audio.value);
                    attachedAudio = null;
                    sound();
                }
                return;
            }
            if (current === generation) {
                holdFrame();
                track.detach(video.value);
                attachedVideo = null;
                status.value = "Live source interrupted";
            }
        });
        next.on(RoomEvent.Disconnected, () => {
            if (current === generation) {
                status.value = "Live picture disconnected · retrying…";
                retry = setTimeout(connect, 3000);
            }
        });
        next.on(RoomEvent.AudioPlaybackStatusChanged, () => {
            if (current === generation && props.audience && !props.recordingFeed) audioBlocked.value = !next.canPlaybackAudio;
        });
        await next.connect(credentials.url, credentials.token, {
            autoSubscribe: true,
        });
        if (current !== generation) await next.disconnect();
    } catch {
        if (current === generation) {
            status.value = "Live picture unavailable · retrying…";
            retry = setTimeout(connect, 3000);
        }
    }
}
watch(
    [
        () => props.endpoint,
        () => props.background?.playback_id,
        () => props.background?.status,
    ],
    connect,
    { immediate: true },
);
watch([() => props.background?.expires_at, () => props.clockOffset], arm);
onBeforeUnmount(() => {
    clearTimeout(holdTimer);
    stop();
});
</script>
<template>
    <div class="live-picture-receiver">
        <video
            ref="video"
            :data-playback-id="background?.playback_id"
            autoplay
            muted
            @playing="!video?.requestVideoFrameCallback && pictureReady()"
            playsinline
            :style="{
                objectFit: background?.fit === 'cover' ? 'cover' : 'contain',
            }"
        ></video>
        <audio ref="audio" autoplay :muted="silent || audience || !!recordingFeed" />
        <canvas
            ref="still"
            v-show="holding"
            aria-hidden="true"
            :style="{
                objectFit: background?.fit === 'cover' ? 'cover' : 'contain',
            }"
        ></canvas>
        <div v-if="status && !holding" role="status">
            {{ audience ? "Standby" : status }}
        </div>
        <button
            v-if="audioBlocked && !silent"
            class="enable-feed-audio"
            @click="audience ? room?.startAudio() : sound()"
        >
            Enable feed sound
        </button>
    </div>
</template>
<style scoped>
.live-picture-receiver {
    position: absolute;
    inset: 0;
    background: #071225;
}
.live-picture-receiver video {
    height: 100%;
    width: 100%;
}
.live-picture-receiver canvas {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    background: #071225;
}
.live-picture-receiver > div {
    position: absolute;
    bottom: 24px;
    left: 24px;
    color: white;
    background: #132345e8;
    padding: 12px 16px;
    font-size: 24px;
    border-radius: 5px;
}
</style>

<style scoped>
.enable-feed-audio {
    position: absolute;
    bottom: 24px;
    left: 24px;
    padding: 12px;
    background: var(--cuepath-navy);
    color: var(--cuepath-white);
    border: 1px solid var(--cuepath-periwinkle);
    border-radius: 6px;
}
</style>
