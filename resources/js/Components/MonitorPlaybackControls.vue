<script setup>
import { computed, ref, onMounted, onBeforeUnmount } from "vue";
import { Play, Pause } from "lucide-vue-next";
import { mediaPosition, shouldPlay } from "../lib/media";
const props = defineProps({
    background: Object,
    label: String,
    busy: Boolean,
    progress: Object,
    localPreview: Boolean,
    clockOffset: { type: Number, default: 0 },
});
const emit = defineEmits(["play", "seek"]);
const now = ref(Date.now()),
    seeking = ref(null);
let timer;
onMounted(() => {
    timer = setInterval(() => (now.value = Date.now()), 250);
});
let seekFrame;
onBeforeUnmount(() => {
    clearInterval(timer);
    cancelAnimationFrame(seekFrame);
});
const duration = computed(
    () =>
        Number(
            props.progress?.duration || props.background?.metadata?.duration,
        ) || 0,
);
const position = computed(
    () =>
        props.progress?.time ??
        mediaPosition(
            props.background,
            now.value + props.clockOffset,
            duration.value,
        ),
);
const playing = computed(() =>
    shouldPlay(props.background, position.value, duration.value),
);
function clock(value) {
    const seconds = Math.floor(Math.max(0, value || 0));
    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, "0")}`;
}
function scrub(event) {
    seeking.value = Number(event.target.value);
    if (!props.localPreview || seekFrame) return;
    seekFrame = requestAnimationFrame(() => {
        seekFrame = null;
        emit("seek", seeking.value);
    });
}
function seek(event) {
    cancelAnimationFrame(seekFrame);
    seekFrame = null;
    emit("seek", Number(event.target.value));
    seeking.value = null;
}
</script>
<template>
    <div
        class="monitor-player"
        role="group"
        :aria-label="`${label} playback controls`"
        @click.stop
    >
        <button
            type="button"
            :disabled="busy"
            :aria-label="`${playing ? 'Pause' : 'Play'} ${label.toLowerCase()}`"
            @click="emit('play', !playing)"
        >
            <component :is="playing ? Pause : Play" :size="16" />
        </button>
        <span class="player-time">{{ clock(seeking ?? position) }}</span>
        <span class="buffer-track">
            <progress
                aria-label="Buffered"
                :value="progress?.buffered || 0"
                :max="duration || 1"
            ></progress>
            <input
                type="range"
                :aria-label="`Seek ${label.toLowerCase()}`"
                min="0"
                :max="duration || 1"
                step="0.1"
                :value="seeking ?? position"
                :disabled="busy || !duration"
                @input="scrub"
                @change="seek"
            />
        </span>
        <span v-if="duration" class="player-time">{{ clock(duration) }}</span>
        <small>{{ progress?.status || "Preparing" }}</small>

    </div>
</template>
<style scoped>
.monitor-player {
    position: relative;
    flex-wrap: wrap;
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 4px 8px;
    color: #fff;
    background: #122447;
}
.buffer-track {
    position: relative;
    flex: 1;
    min-width: 40px;
}
.buffer-track progress {
    position: absolute;
    bottom: 0;
    width: 100%;
    height: 3px;
}
.buffer-track input {
    width: 100%;
    margin: 0;
}
button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    min-height: 30px;
    padding: 4px 6px;
    border: 1px solid #ffffff65;
    border-radius: 5px;
    background: #122447;
    color: #fff;
    cursor: pointer;
    font-size: 10px;
}
button:disabled,
input:disabled {
    opacity: 0.45;
    cursor: default;
}
button:focus-visible,
input:focus-visible {
    outline: 2px solid #d7e983;
    outline-offset: 2px;
}
input {
    flex: 1;
    min-width: 20px;
    accent-color: #9bb202;
    cursor: pointer;
}
.player-time {
    font-size: 10px;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
</style>
