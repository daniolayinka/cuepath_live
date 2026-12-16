<script setup>
import { ref, computed, onMounted } from "vue";
import {
    Volume2,
    VolumeX,
    SlidersHorizontal,
    Headphones,
    X,
} from "lucide-vue-next";
const props = defineProps({
    audio: Object,
    controller: Object,
    listen: String,
    title: String,
    transportAvailable: Boolean,
    open: Boolean,
});
const emit = defineEmits(["listen", "open"]);
const device = ref(""),
    processing = ref("mixer");
const a = computed(() => props.audio || {});
const local = computed(() => props.controller.state.mainStatus === "ready");
const stateLabel = computed(() =>
    local.value
        ? a.value.main_active
            ? props.controller.state.mainLabel
            : "Connecting delivery…"
        : a.value.main_active
          ? "Connected in another Studio tab"
          : a.value.main_reserved
            ? "Connecting in another Studio tab"
            : "No input connected",
);
function level(key, event) {
    props.controller.settings({ [key]: Number(event.target.value) / 100 });
}
onMounted(() => props.controller.refreshDevices().catch(() => {}));
</script>
<template>
    <section class="studio-audio-panel" aria-label="Live audio controls">
        <header>
            <strong><Volume2 :size="14" />Live audio</strong
            ><button @click="emit('open', !open)" :aria-expanded="open">
                <SlidersHorizontal :size="13" />Audio setup
            </button>
        </header>
        <div class="audio-channel">
            <div>
                <strong>Main</strong
                ><small :title="stateLabel">{{ stateLabel }}</small
                ><meter
                    v-if="local"
                    min="0"
                    max="1"
                    :value="controller.state.mainLevel"
                    aria-label="Main input level"
                ></meter>
            </div>
            <input
                aria-label="Main volume"
                type="range"
                min="0"
                max="100"
                :value="Math.round((a.main_gain ?? 1) * 100)"
                @change="level('main_gain', $event)"
            />
            <button
                :aria-pressed="!!a.main_muted"
                :class="{ muted: a.main_muted }"
                @click="controller.settings({ main_muted: !a.main_muted })"
            >
                <component
                    :is="a.main_muted ? VolumeX : Volume2"
                    :size="14"
                />{{ a.main_muted ? "Unmute Main" : "Mute Main" }}
            </button>
        </div>
        <div class="audio-channel">
            <div>
                <strong>Live clip</strong
                ><small :title="title">{{
                    a.clip_available
                        ? `${title || "Video"} · ${a.clip_status}`
                        : "No clip Live"
                }}</small>
            </div>
            <input
                aria-label="Live clip volume"
                type="range"
                min="0"
                max="100"
                :disabled="!a.clip_available"
                :value="Math.round((a.clip_gain ?? 1) * 100)"
                @change="level('clip_gain', $event)"
            />
            <button
                :disabled="!a.clip_available"
                :aria-pressed="!!a.clip_muted"
                :class="{ muted: a.clip_muted && a.clip_available }"
                @click="controller.settings({ clip_muted: !a.clip_muted })"
            >
                <component
                    :is="a.clip_muted ? VolumeX : Volume2"
                    :size="14"
                />{{ a.clip_muted ? "Unmute clip" : "Mute clip" }}
            </button>
        </div>
        <div v-if="a.clip_available && a.main_active" class="duck-status">
            <span>{{
                a.ducking
                    ? `Main reduced to ${Math.round((a.duck_level ?? 0.25) * 100)}%`
                    : a.main_restored
                      ? "Main restored manually"
                      : "Main at normal level"
            }}</span><button
                @click="controller.settings({ restore_main: !a.main_restored })"
            >
                {{
                    a.main_restored ? "Use automatic reduction" : "Restore Main"
                }}
            </button>
        </div>
        <div class="listen-row">
            <span><Headphones :size="13" />Listen</span>
            <div role="group" aria-label="Headphone listening channel">
                <button
                    v-for="choice in [
                        ['', 'Off'],
                        ['main', 'Main'],
                        ['preview', 'Preview'],
                        ['live', 'Programme'],
                    ]"
                    :key="choice[0]"
                    :aria-pressed="listen === choice[0]"
                    :disabled="choice[0] === 'main' && !local"
                    @click="emit('listen', choice[0])"
                >
                    {{ choice[1] }}
                </button>
            </div>
        </div>
        <p v-if="controller.error.value" role="alert" class="audio-error">
            {{ controller.error.value }}
        </p>
        <div v-if="open" class="audio-setup">
            <header>
                <strong>Main input & output</strong
                ><button
                    @click="emit('open', false)"
                    aria-label="Close audio setup"
                >
                    <X :size="14" />
                </button>
            </header>
            <p>
                Main is independent of video. Choose a specific sound card or
                microphone; nothing connects automatically.
            </p>
            <label
                >Main audio input<select
                    aria-label="Main audio input"
                    v-model="device"
                    :disabled="controller.busy.value || local"
                >
                    <option value="">Choose an input</option>
                    <option
                        v-for="d in controller.devices.value"
                        :value="d.deviceId"
                        :key="d.deviceId"
                    >
                        {{ d.label || "Audio input" }}
                    </option>
                </select></label
            >
            <button v-if="!local" @click="controller.allowDevices()">
                Allow device access / refresh inputs
            </button>
            <label
                >Input processing<select v-model="processing" :disabled="local">
                    <option value="mixer">Sound card / mixer</option>
                    <option value="microphone">
                        Microphone (speech cleanup)
                    </option>
                </select></label
            >
            <p v-if="!transportAvailable">
                Main delivery is not configured on this installation. Clip
                controls remain available.
            </p>
            <button v-if="local" @click="controller.disconnect()">
                Disconnect Main
            </button>
            <button
                v-else
                :disabled="
                    !device || !transportAvailable || controller.busy.value
                "
                @click="
                    controller.connect(device, processing, !!a.main_reserved)
                "
            >
                {{
                    controller.busy.value
                        ? "Connecting…"
                        : a.main_reserved
                          ? "Take over Main"
                          : "Connect Main"
                }}
            </button>
            <label
                >Main level during clip playback
                <strong>{{ Math.round((a.duck_level ?? 0.25) * 100) }}%</strong
                ><input
                    aria-label="Main reduction during clip playback"
                    type="range"
                    min="0"
                    max="99"
                    :value="Math.round((a.duck_level ?? 0.25) * 100)"
                    @change="level('duck_level', $event)"
            /></label>
            <p>
                Main returns on pause, end, stop, failure or clip mute. Main
                mute stays as you set it.
            </p>
            <label
                >Programme volume<input
                    aria-label="Programme volume"
                    type="range"
                    min="0"
                    max="100"
                    :value="Math.round((a.programme_gain ?? 1) * 100)"
                    @change="level('programme_gain', $event)"
            /></label>
            <button
                :aria-pressed="!!a.programme_muted"
                :class="{ muted: a.programme_muted }"
                @click="
                    controller.settings({ programme_muted: !a.programme_muted })
                "
            >
                {{ a.programme_muted ? "Unmute Programme" : "Mute Programme" }}
            </button>
            <p>
                Listen plays one channel on this computer. It does not change
                audience sound.
            </p>
        </div>
    </section>
</template>
<style scoped>
.studio-audio-panel {
    flex: none;
    border: 1px solid var(--ui-divider, #a5afd0);
    border-radius: 12px;
    background: var(--ui-surface, #f8f9fe);
    padding: 10px 12px;
    color: var(--ui-ink, #10234c);
    font-size: 11px;
    position: relative;
}
.studio-audio-panel header,
.listen-row,
.duck-status {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.studio-audio-panel header strong,
.listen-row > span {
    display: flex;
    align-items: center;
    gap: 5px;
}
.studio-audio-panel button {
    border: 1px solid var(--ui-divider, #a5afd0);
    border-radius: 5px;
    padding: 5px 7px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    background: transparent;
    color: inherit;
    font: inherit;
    cursor: pointer;
    white-space: nowrap;
}
.studio-audio-panel button:disabled {
    opacity: 0.45;
    cursor: default;
}
.studio-audio-panel button.muted {
    background: #a72132;
    color: white;
    border-color: #a72132;
}
.audio-channel {
    display: grid;
    grid-template-columns: minmax(85px, 1fr) minmax(45px, 80px) 94px;
    gap: 8px;
    align-items: center;
    margin-top: 10px;
}
.audio-channel strong {
    display: block;
}
.audio-channel small {
    display: block;
    font-size: 10px;
    opacity: 0.7;
    max-width: 180px;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}
.audio-channel input {
    width: 100%;
    accent-color: #748400;
}
.audio-channel meter {
    display: block;
    width: 100%;
    height: 6px;
    margin-top: 3px;
}
.listen-row {
    border-top: 1px solid var(--ui-divider, #a5afd0);
    margin-top: 10px;
    padding-top: 8px;
}
.listen-row > div {
    display: flex;
    gap: 3px;
}
.listen-row button[aria-pressed="true"] {
    background: #dce2ff;
    color: #10234c;
}
.duck-status {
    margin-top: 8px;
    font-size: 10px;
}
.audio-error {
    color: #b1263a;
    margin: 8px 0 0;
}
.audio-setup {
    position: fixed;
    right: 24px;
    top: 76px;
    z-index: 50;
    width: min(350px, 90vw);
    max-height: calc(100dvh - 100px);
    overflow: auto;
    border: 1px solid var(--ui-divider, #a5afd0);
    background: var(--ui-surface, #f8f9fe);
    box-shadow: 0 10px 35px #07193640;
    border-radius: 12px;
    padding: 16px;
    font-size: 12px;
}
.audio-setup p {
    line-height: 1.5;
    opacity: 0.8;
    margin: 10px 0;
}
.audio-setup label {
    display: block;
    margin: 12px 0;
}
.audio-setup select {
    display: block;
    width: 100%;
    margin-top: 5px;
    border: 1px solid var(--ui-divider, #a5afd0);
    border-radius: 5px;
    padding: 7px;
    background: inherit;
    color: inherit;
}
.audio-setup input {
    width: 100%;
    display: block;
    margin-top: 5px;
}
.audio-setup header strong {
    font-size: 14px;
}
</style>
