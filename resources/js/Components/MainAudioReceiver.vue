<script setup>
import { ref, watch, onBeforeUnmount } from "vue";
import { api } from "../lib/api";
const props = defineProps({
    endpoint: String,
    recordingMain: Function,
    audience: Boolean,
    audio: Object,
    quiet: Boolean,
    clockOffset: { type: Number, default: 0 },
});
const container = ref(null),
    blocked = ref(false);
let room,
    generation = 0,
    expiry,
    receivedTrack;
function stop() {
    generation++;
    receivedTrack = null;
    props.recordingMain?.(null);
    clearTimeout(expiry);
    const old = room;
    room = null;
    old?.disconnect();
    container.value?.replaceChildren();
}
function mute() {
    const muted = props.quiet || !props.audio?.main_sent ||
        !!props.audio?.main_muted || !!props.audio?.programme_muted;
    props.recordingMain?.(muted ? null : receivedTrack?.mediaStreamTrack);
    if (props.audience && !props.recordingMain) {
        receivedTrack?.setVolume(muted ? 0 : 1);
        return;
    }
    container.value?.querySelectorAll("audio").forEach((el) => {
        el.muted = muted || !!props.recordingMain;
    });
}
async function connect() {
    stop();
    if (
        !props.endpoint ||
        !props.audio?.main_active ||
        props.quiet ||
        !props.audio?.main_sent
    )
        return;
    armExpiry();
    const current = generation;
    try {
        const credentials = await api(props.endpoint);
        const { Room, RoomEvent, Track } = await import("livekit-client");
        if (current !== generation) return;
        const next = new Room({ webAudioMix: props.audience && !props.recordingMain });
        room = next;
        next.on(RoomEvent.TrackSubscribed, (track, pub, participant) => {
            if (
                current !== generation ||
                track.kind !== Track.Kind.Audio ||
                participant.identity !== credentials.identity
            )
                return;
            receivedTrack = track;
            if (props.audience && !props.recordingMain) mute();
            const el = track.attach();
            if (props.recordingMain) el.muted = true;
            el.autoplay = true;
            container.value?.append(el);
            mute();
        });
        next.on(RoomEvent.TrackUnsubscribed, (track) => {
            if (current === generation && track === receivedTrack) {
                receivedTrack = null;
                mute();
            }
            track.detach().forEach((el) => el.remove());
        });
        next.on(RoomEvent.AudioPlaybackStatusChanged, () => {
            blocked.value = !next.canPlaybackAudio;
        });
        await next.connect(credentials.url, credentials.token, {
            autoSubscribe: true,
        });
        if (current !== generation) {
            await next.disconnect();
            return;
        }
        if (!props.quiet)
            await next.startAudio().catch(() => {
                blocked.value = true;
            });
    } catch {
        if (current === generation) stop();
    }
}
watch(
    [
        () => props.endpoint,
        () => props.audio?.main_generation,
        () => props.audio?.main_active,
        () => props.audio?.main_sent,
        () => props.quiet,
    ],
    connect,
    { immediate: true },
);
function armExpiry() {
    clearTimeout(expiry);
    const value = props.audio?.main_expires_at;
    if (value)
        expiry = setTimeout(
            stop,
            Math.max(0, value - Date.now() - props.clockOffset),
        );
}
watch(() => [props.audio?.main_expires_at, props.clockOffset], armExpiry, {
    immediate: true,
});
watch(
    () => [props.quiet, props.audio?.main_muted, props.audio?.programme_muted],
    () => {
        mute();
        if (!props.quiet)
            room?.startAudio().catch(() => {
                blocked.value = true;
            });
    },
);
async function enable() {
    await room?.startAudio();
    blocked.value = false;
}
onBeforeUnmount(stop);
</script>
<template>
    <div class="main-audio-receiver">
        <div ref="container" hidden></div>
        <button v-if="blocked && !quiet" @click="enable">
            Enable Main sound
        </button>
    </div>
</template>
<style scoped>
.main-audio-receiver {
    position: absolute;
    bottom: 12px;
    left: 12px;
    z-index: 4;
}
.main-audio-receiver button {
    background: #172239;
    color: #fff;
    border: 1px solid #aaa;
    border-radius: 5px;
    padding: 10px;
}
</style>
