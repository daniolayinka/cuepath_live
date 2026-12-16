<script setup>
import { ref, watch, onBeforeUnmount, nextTick } from "vue";
import { Room, RoomEvent, Track } from "livekit-client";
import { api } from "../lib/api";
const props = defineProps({
    endpoint: String,
    credentials: Object,
    filterIdentity: String,
    capability: { type: String, default: "programme" },
    connectionId: String,
    quiet: Boolean,
    volume: { type: Number, default: 1 },
    refreshKey: [String, Number],
});
const emit = defineEmits(["error", "connected"]);
const container = ref(null),
    error = ref(""),
    blocked = ref(false);
let room = null,
    generation = 0;
async function disconnect() {
    generation++;
    const old = room;
    room = null;
    await old?.disconnect();
    container.value?.replaceChildren();
}
async function connect() {
    await disconnect();
    if (!props.endpoint && !props.credentials) return;
    const current = generation;
    error.value = "";
    try {
        const credentials =
            props.credentials ||
            (await api(props.endpoint, "POST", {
                capability: props.capability,
                connection_id: props.connectionId,
            }));
        if (current !== generation) return;
        const next = new Room({ adaptiveStream: true, dynacast: true });
        room = next;
        next.on(
            RoomEvent.TrackSubscribed,
            (track, publication, participant) => {
                if (
                    props.filterIdentity &&
                    participant.identity !== props.filterIdentity
                )
                    return;
                if (current !== generation) return;
                const element = track.attach();
                if (track.kind === Track.Kind.Video) {
                    element.playsInline = true;
                    element.muted = true;
                } else {
                    element.muted = props.quiet;
                    element.volume = props.volume;
                    element.autoplay = true;
                }
                container.value?.append(element);
            },
        );
        next.on(RoomEvent.TrackUnsubscribed, (track) =>
            track.detach().forEach((el) => el.remove()),
        );
        next.on(RoomEvent.Disconnected, () => {
            if (current === generation) {
                error.value = "Media disconnected. Reconnect to continue.";
                emit("error", error.value);
            }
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
        await next.startAudio().catch(() => {
            blocked.value = true;
        });
        emit("connected");
    } catch (e) {
        if (current === generation) {
            error.value = e.message;
            emit("error", e.message);
        }
    }
}
async function enableAudio() {
    await room?.startAudio();
    blocked.value = false;
}
watch(
    () => [
        props.endpoint,
        props.credentials,
        props.capability,
        props.connectionId,
        props.refreshKey,
    ],
    async () => {
        await nextTick();
        connect();
    },
    { immediate: true },
);
watch(
    () => [props.quiet, props.volume],
    () =>
        container.value?.querySelectorAll("audio").forEach((el) => {
            el.muted = props.quiet;
            el.volume = props.volume;
        }),
);
onBeforeUnmount(disconnect);
defineExpose({ disconnect, reconnect: connect });
</script>
<template>
    <div class="connect-player">
        <div ref="container" class="connect-player-tracks"></div>
        <div v-if="error" class="connect-player-message" role="alert">
            <p>{{ error }}</p>
            <button class="connect-button" @click="connect">
                Reconnect media
            </button>
        </div>
        <button
            v-if="blocked && !quiet"
            class="connect-button connect-enable-audio"
            @click="enableAudio"
        >
            Enable sound
        </button>
    </div>
</template>
<style scoped>
.connect-player,
.connect-player-tracks {
    width: 100%;
    height: 100%;
    position: relative;
}
.connect-player-tracks:deep(video) {
    width: 100%;
    height: 100%;
    object-fit: contain;
    position: absolute;
    inset: 0;
}
.connect-player-tracks:deep(audio) {
    display: none;
}
.connect-player-message {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    padding: 20px;
    background: #0b1424ee;
    color: #d4ddea;
}
.connect-enable-audio {
    position: absolute;
    bottom: 18px;
    left: 18px;
}
</style>
