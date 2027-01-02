<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from "vue";
import {
    Volume2,
    VolumeX,
    SlidersHorizontal,
    Headphones,
    X,
} from "lucide-vue-next";
const props = defineProps({
    operatorId: { type: [Number, String], required: true },
    audio: Object,
    controller: Object,
    listen: String,
    title: String,
    sourceMuted: Boolean,
    liveInputPlayback: String,
    previewAvailable: Boolean,
    previewTitle: String,
    transportAvailable: Boolean,
    open: Boolean,
});
const emit = defineEmits(["listen", "open"]);
const preferredDevice = ref(""),
    processing = ref("mixer");
const preferenceKey = `cuepath:main-audio:${props.operatorId}`;
try {
    const saved = JSON.parse(localStorage.getItem(preferenceKey));
    if (typeof saved?.deviceId === "string") preferredDevice.value = saved.deviceId;
    if (saved?.processing === "microphone") processing.value = "microphone";
} catch {
    // Setup remains available when browser storage is restricted.
}
const device = computed({
    get: () => props.controller.devices.value.some(d => d.deviceId === preferredDevice.value)
        ? preferredDevice.value : "",
    set: value => { preferredDevice.value = value; },
});
watch([preferredDevice, processing], ([deviceId, mode]) => {
    try {
        localStorage.setItem(preferenceKey, JSON.stringify({ deviceId, processing: mode }));
    } catch {
        // Keep the selections for this session.
    }
});
watch(() => props.controller.state.mainStatus, status => {
    if (status === "ready") {
        preferredDevice.value = props.controller.state.mainDeviceId;
        processing.value = props.controller.state.mainProcessing;
    }
}, { immediate: true });
const a = computed(() => props.audio || {});
const mediaAudioStatus = computed(() => {
    if (!a.value.clip_available) return "No audio";
    if (props.sourceMuted) return "Source muted";
    if (a.value.clip_muted || a.value.clip_gain === 0) return "Media muted";
    if (!a.value.main_sent) return "Local only";
    if (a.value.programme_muted || a.value.programme_gain === 0) return "Programme muted";
    return a.value.clip_status === "playing" ? "On air" : a.value.clip_status;
});
const sendingMix = computed(() => !!a.value.main_sent && !a.value.programme_muted);
const mediaMuted = computed(() => props.sourceMuted || !!a.value.clip_muted);
function toggleMediaMute() {
    props.controller.settings(props.liveInputPlayback
        ? { live_input_playback: props.liveInputPlayback, clip_muted: !mediaMuted.value }
        : { clip_muted: !mediaMuted.value });
}
const local = computed(() => props.controller.state.mainStatus === "ready");
const stateLabel = computed(() =>
    local.value
        ? a.value.main_active && props.controller.state.mainPublishing
            ? props.controller.state.mainLabel
            : a.value.main_sent
              ? props.controller.busy.value
                  ? "Connecting delivery…"
                  : `${props.controller.state.mainLabel} · Local input`
              : `${props.controller.state.mainLabel} · Local only`
        : a.value.main_active
          ? "Connected in another Studio tab"
          : a.value.main_reserved
            ? "Connecting in another Studio tab"
            : "No input connected",
);
function level(key, event) {
    props.controller.settings({ [key]: Number(event.target.value) / 100 });
}
function refreshInputs() {
    props.controller.refreshDevices().catch(() => {});
}
onMounted(() => {
    refreshInputs();
    navigator.mediaDevices?.addEventListener("devicechange", refreshInputs);
});
onBeforeUnmount(() => navigator.mediaDevices?.removeEventListener("devicechange", refreshInputs));
</script>
<template>
    <section class="studio-audio-panel" aria-label="Live audio controls">
        <header>
            <strong><Volume2 :size="14" />Audio controls</strong
            ><button
                aria-label="Audio setup"
                title="Audio setup"
                @click="emit('open', !open)"
                :aria-expanded="open"
            >
                <SlidersHorizontal :size="13" />Setup
            </button>
        </header>
        <div class="audio-channel">
            <div class="channel-name">
                <strong
                    >Main
                    <span
                        class="route-status"
                        :class="{ sending: a.main_sent && a.main_active }"
                        :title="
                            a.main_sent
                                ? a.main_active
                                    ? 'Main is being sent to OBS'
                                    : 'Main delivery requested'
                                : 'Main is local only'
                        "
                        >{{
                            a.main_sent
                                ? a.main_active
                                    ? "Sending"
                                    : "Pending"
                                : "Local"
                        }}</span
                    ></strong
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
                class="mute-control"
                :aria-label="a.main_muted ? 'Unmute Main' : 'Mute Main'"
                :title="
                    a.main_muted ? 'Unmute Main for OBS' : 'Mute Main for OBS'
                "
                :aria-pressed="!!a.main_muted"
                :class="{ muted: a.main_muted }"
                @click="controller.settings({ main_muted: !a.main_muted })"
            >
                <component :is="a.main_muted ? VolumeX : Volume2" :size="14" />
            </button>

        </div>
        <button
            v-if="local && a.main_sent && !controller.state.mainPublishing"
            @click="controller.takeoverMain()"
        >
            {{
                a.main_reserved || a.main_active
                    ? "Take over Main delivery"
                    : "Start Main delivery"
            }}
        </button>
        <div class="audio-channel">
            <div class="channel-name">
                <strong>Live media</strong
                ><small :title="title">{{
                    a.clip_available
                        ? `${title || "Video"} · ${a.clip_status}`
                        : "No media audio Live"
                }}</small>
            </div>
            <input
                aria-label="Live media volume"
                type="range"
                min="0"
                max="100"
                :disabled="!a.clip_available"
                :value="Math.round((a.clip_gain ?? 1) * 100)"
                @change="level('clip_gain', $event)"
            />
            <button
                :disabled="!a.clip_available"
                class="mute-control"
                :aria-label="
                    mediaMuted ? 'Unmute Live media' : 'Mute Live media'
                "
                :title="
                    mediaMuted
                        ? 'Unmute Live media for OBS'
                        : 'Mute Live media for OBS'
                "
                :aria-pressed="!!mediaMuted"
                :class="{ muted: mediaMuted && a.clip_available }"
                @click="toggleMediaMute()"
            >
                <component :is="mediaMuted ? VolumeX : Volume2" :size="14" />
            </button>
            <span class="media-route" :title="sourceMuted ? 'Unmute Source audio in Live inputs to include it in the programme.' : mediaAudioStatus">
                {{ mediaAudioStatus }}
            </span>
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
        <div class="programme-send">
            <strong>Programme audio</strong>
            <button class="send-control" :aria-pressed="sendingMix"
                title="Send unmuted Main and Live media to the programme output and recording"
                @click="controller.settings({ main_sent: !sendingMix, programme_muted: sendingMix })">
                {{ sendingMix ? "Stop send" : "Send to OBS" }}
            </button>
        </div>
        <div class="listen-row">
            <span><Headphones :size="13" />Monitor</span>
            <div role="group" aria-label="Local monitoring channel">
                <button
                    v-for="choice in [
                        ['', 'Off'],
                        ['main', 'Main'],
                        ['preview', 'Preview'],
                        ['live', 'Live'],
                    ]"
                    :key="choice[0]"
                    :aria-label="
                        choice[0] === 'live' ? 'Live media' : choice[1]
                    "
                    :title="
                        choice[0] === ''
                            ? 'Turn local monitoring off'
                            : `Monitor ${choice[1]} on this computer only`
                    "
                    :aria-pressed="listen === choice[0]"
                    :disabled="
                        (choice[0] === 'main' && !local) ||
                        (choice[0] === 'preview' && !previewAvailable) ||
                        (choice[0] === 'live' && !a.clip_available)
                    "
                    @click="
                        emit('listen', listen === choice[0] ? '' : choice[0])
                    "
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
                OBS delivery for Main is not configured. You can still connect
                and monitor Main locally.
            </p>
            <button v-if="local" @click="controller.disconnect()">
                Disconnect Main
            </button>
            <button
                v-else
                :disabled="!device || controller.busy.value"
                @click="controller.connect(device, processing)"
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
                >Monitor output<select
                    aria-label="Monitor output"
                    :value="controller.monitorOutput.value"
                    @change="controller.setMonitorOutput($event.target.value)"
                >
                    <option value="">System speakers / headphones</option>
                    <option
                        v-for="output in controller.outputDevices.value"
                        :key="output.deviceId"
                        :value="output.deviceId"
                    >
                        {{ output.label || "Audio output" }}
                    </option>
                </select></label
            >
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
                Monitor plays one source on this computer only. Turning it off
                does not mute OBS. The projector is always silent.
            </p>
        </div>
    </section>
</template>
<style scoped>
.programme-send { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.studio-audio-panel {
    flex: none;
    border: 1px solid var(--ui-divider, #a5afd0);
    border-radius: 12px;
    background: var(--ui-surface, #f8f9fe);
    padding: 8px 10px;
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
    min-height: var(--cuepath-button-height-sm, 32px);
    border: 1px solid var(--ui-divider, #a5afd0);
    border-radius: var(--cuepath-button-radius, 5px);
    padding: 5px 7px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    background: transparent;
    color: inherit;
    font: inherit;
    font-weight: var(--cuepath-button-font-weight, 600);
    cursor: pointer;
    white-space: nowrap;
}
.studio-audio-panel button:disabled {
    opacity: 0.45;
    cursor: default;
}
.studio-audio-panel button.muted {
    background: var(--cuepath-error);
    color: var(--cuepath-white);
    border-color: var(--cuepath-error);
}
.studio-audio-panel button:focus-visible {
    outline: 2px solid var(--ui-focus);
    outline-offset: 2px;
}
.studio-audio-panel .mute-control {
    padding: 5px;
    min-height: var(--cuepath-button-height-sm, 32px);
}
.studio-audio-panel .send-control {
    min-height: var(--cuepath-button-height-sm, 32px);
    padding: 5px 4px;
}
.send-control[aria-pressed="true"] {
    background: var(--ui-selected);
    border-color: var(--ui-focus);
}
.route-status {
    font-size: 9px;
    font-weight: 400;
    color: var(--ui-muted);
}
.route-status.sending {
    font-weight: 700;
    color: var(--ui-ink);
}
.media-route {
    text-align: center;
    font-size: 10px;
    color: var(--ui-muted);
}
.audio-channel {
    display: grid;
    grid-template-columns: minmax(70px, 1fr) minmax(44px, 64px) 28px 76px;
    gap: 6px;
    align-items: center;
    margin-top: 8px;
}
.channel-name {
    min-width: 0;
}
.audio-channel strong {
    display: flex;
    align-items: center;
    gap: 5px;
}
.audio-channel small {
    display: block;
    font-size: 10px;
    opacity: 0.7;
    max-width: 100%;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}
.audio-channel input {
    width: 100%;
    accent-color: var(--cuepath-lime);
}
.audio-channel meter {
    display: block;
    width: 100%;
    height: 6px;
    margin-top: 3px;
}
.listen-row {
    border-top: 1px solid var(--ui-divider, #a5afd0);
    margin-top: 8px;
    padding-top: 6px;
}
.listen-row > div {
    display: flex;
    gap: 3px;
}
.listen-row button[aria-pressed="true"] {
    background: var(--ui-selected);
    border-color: var(--ui-focus);
    color: var(--ui-ink);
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
    border-radius: var(--cuepath-button-radius, 5px);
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
@media (pointer: coarse) {
    .studio-audio-panel button,
    .studio-audio-panel .mute-control,
    .studio-audio-panel .send-control {
        min-height: var(--cuepath-button-touch-size, 44px);
        min-width: var(--cuepath-button-touch-size, 44px);
    }
    .audio-channel {
        grid-template-columns: minmax(70px, 1fr) minmax(44px, 64px) 44px 76px;
    }
}
</style>
