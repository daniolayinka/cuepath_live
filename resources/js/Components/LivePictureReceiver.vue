<script setup>
import { ref, watch, onBeforeUnmount } from "vue";
import { api } from "../lib/api";
const props = defineProps({
    endpoint: String,
    background: Object,
    clockOffset: { type: Number, default: 0 },
});
const video = ref(null),
    status = ref("Connecting live picture…");
let room,
    generation = 0,
    expiry,
    retry;
function stop() {
    generation++;
    clearTimeout(expiry);
    clearTimeout(retry);
    const old = room;
    room = null;
    old?.disconnect();
    if (video.value) video.value.srcObject = null;
}
function arm() {
    clearTimeout(expiry);
    if (props.background?.expires_at)
        expiry = setTimeout(
            () => {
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
    stop();
    if (!props.endpoint || props.background?.status !== "live") {
        status.value =
            "Live source interrupted · reconnect and Send Live again";
        return;
    }
    const current = generation;
    arm();
    status.value = "Connecting live picture…";
    try {
        const credentials = await api(props.endpoint);
        const { Room, RoomEvent, Track } = await import("livekit-client");
        if (current !== generation) return;
        const next = new Room();
        room = next;
        next.on(RoomEvent.TrackSubscribed, (track, pub, participant) => {
            if (
                current !== generation ||
                track.kind !== Track.Kind.Video ||
                participant.identity !== credentials.identity
            )
                return;
            video.value.srcObject = new MediaStream([track.mediaStreamTrack]);
            video.value.play().catch(() => {});
            status.value = "";
        });
        next.on(RoomEvent.TrackUnsubscribed, () => {
            if (current === generation) {
                video.value.srcObject = null;
                status.value = "Live source interrupted";
            }
        });
        next.on(RoomEvent.Disconnected, () => {
            if (current === generation) {
                status.value = "Live picture disconnected · retrying…";
                retry = setTimeout(connect, 3000);
            }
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
onBeforeUnmount(stop);
</script>
<template>
    <div class="live-picture-receiver">
        <video
            ref="video"
            autoplay
            muted
            playsinline
            :style="{
                objectFit: background?.fit === 'cover' ? 'cover' : 'contain',
            }"
        ></video>
        <div v-if="status" role="status">{{ status }}</div>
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
