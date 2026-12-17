<script setup>
import { ref, watch, onBeforeUnmount, nextTick } from "vue";
import { createVdoReceiver } from "../lib/vdo-receiver";
const props = defineProps({
    input: Object,
    quiet: { type: Boolean, default: true },
});
const emit = defineEmits(["status"]);
const video = ref(null),
    frame = ref(null),
    blocked = ref(false);
let receiver,
    sequence = 0;
watch(
    () => props.input,
    async (input) => {
        const current = ++sequence;
        receiver?.dispose();
        receiver = null;
        await nextTick();
        if (current !== sequence || !input) return;
        if (input.type === "vdo" && !input.stream) {
            try {
                receiver = createVdoReceiver(frame.value, input.receiver_url, {
                    changed: (s) => emit("status", { id: input.id, ...s }),
                });
            } catch (e) {
                emit("status", {
                    id: input.id,
                    status: "error",
                    message: e.message,
                });
            }
        } else if (video.value) {
            video.value.srcObject = input.stream;
            video.value.play().catch(() => {
                if (!props.quiet) blocked.value = true;
            });
        }
    },
    { immediate: true },
);
function monitor() {
    if (!video.value || props.quiet) return;
    video.value
        .play()
        .then(() => (blocked.value = false))
        .catch(() => (blocked.value = true));
}
watch(() => props.quiet, monitor);
onBeforeUnmount(() => {
    sequence++;
    receiver?.dispose();
});
</script>
<template>
    <div class="live-input-picture">
        <iframe
            v-if="input?.type === 'vdo' && !input.stream"
            ref="frame"
            title="VDO.Ninja live input"
            allow="autoplay"
            referrerpolicy="no-referrer"
        ></iframe
        ><video
            v-else-if="input"
            ref="video"
            autoplay
            :muted="quiet"
            playsinline
            @playing="emit('status', { id: input.id, status: 'ready' })"
            @loadeddata="emit('status', { id: input.id, status: 'ready' })"
            @error="emit('status', { id: input.id, status: 'interrupted' })"
        ></video>
        <button v-if="blocked && !quiet" @click="monitor">
            Enable monitor sound
        </button>
    </div>
</template>
<style scoped>
.live-input-picture {
    position: absolute;
    inset: 0;
    background: #071225;
}
.live-input-picture video,
.live-input-picture iframe {
    width: 100%;
    height: 100%;
    object-fit: contain;
    border: 0;
    pointer-events: none;
}
</style>

<style scoped>
.live-input-picture button {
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
