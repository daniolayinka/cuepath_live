<script setup>
import { computed, ref, onMounted, onBeforeUnmount } from "vue";
import { Play, Pause, Headphones, VolumeX } from "lucide-vue-next";
import { mediaPosition, shouldPlay } from "../lib/media";
const props = defineProps({
    background: Object,
    label: String,
    audible: Boolean,
    soundDisabled: Boolean,
    busy: Boolean,
    clockOffset: { type: Number, default: 0 },
});
const emit = defineEmits(["play", "seek", "sound"]);
const now = ref(Date.now()),
    seeking = ref(null);
let timer;
onMounted(() => {
    timer = setInterval(() => (now.value = Date.now()), 250);
});
onBeforeUnmount(() => clearInterval(timer));
const duration = computed(
    () => Number(props.background?.metadata?.duration) || 0,
);
const position = computed(() =>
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
function seek(event) {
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
        <input
            type="range"
            :aria-label="`Seek ${label.toLowerCase()}`"
            min="0"
            :max="duration || 1"
            step="0.1"
            :value="seeking ?? position"
            :disabled="busy || !duration"
            @input="seeking = Number($event.target.value)"
            @change="seek"
        />
        <span v-if="duration" class="player-time">{{ clock(duration) }}</span>
        <button
            type="button"
            :aria-label="`Listen to ${label}`"
            :disabled="soundDisabled"
            :aria-pressed="audible"
            :title="
                soundDisabled
                    ? 'Audience output is muted. Use Unmute output to restore it.'
                    : `${label} listening ${audible ? 'on' : 'off'} on this device only. Use headphones; this does not mute audience audio.`
            "
            :class="{ audible }"
            @click="emit('sound')"
        >
            <component :is="audible ? Headphones : VolumeX" :size="16" />
            <span>Listen {{ audible ? "on" : "off" }}</span>
        </button>
    </div>
</template>
<style scoped>
.monitor-player {
    position: absolute;
    z-index: 8;
    bottom: 0;
    left: 0;
    right: 0;
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 20px 8px 7px;
    color: #fff;
    background: linear-gradient(transparent, rgba(5, 12, 30, 0.92));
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
button.audible {
    background: #9bb202;
    color: #0b1b42;
    border-color: #9bb202;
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
