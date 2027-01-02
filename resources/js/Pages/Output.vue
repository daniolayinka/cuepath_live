<script setup>
import { computed, watch, ref, onMounted, onBeforeUnmount } from "vue";
import BufferedProgramme from "../Components/BufferedProgramme.vue";
import ReceiverCountdown from "../Components/ReceiverCountdown.vue";
import GraphicStage from "../Components/GraphicStage.vue";
import { useLiveFeed } from "../lib/feed";
const props = defineProps({ token: String, settings: Object, initial: Object, autoBuffer: Boolean, initialBuffer: Object });
const { closingAt, closed, state, clockOffset, programmeBuffer, reachable, revoked } = useLiveFeed(
    `/output/${props.token}/state${props.autoBuffer ? "?buffer=1" : ""}`,
    props.token,
    props.settings,
    props.initial,
);
// Allow the isolated renderer to acquire its silent tab monitor before opening any audible media.
const waitForCapture = new URLSearchParams(location.search).get("renderer") === "1";
const captureReady = ref(!waitForCapture);
const controlsVisible = ref(false);
const locallyMuted = ref(false);
function toggleAudio() {
    locallyMuted.value = !locallyMuted.value;
}
function handleKey(event) {
    if (event.key.toLowerCase() === "m" && !event.repeat) toggleAudio();
    if (event.key === "Escape") controlsVisible.value = false;
}
onMounted(() => window.addEventListener("keydown", handleKey));
onBeforeUnmount(() => window.removeEventListener("keydown", handleKey));
const recordingMain = ref(null);
const recordingFeed = ref(null);
function startRenderer(event) {
    recordingMain.value = event.detail?.recordingMain ?? null;
    recordingFeed.value = event.detail?.recordingFeed ?? null;
    captureReady.value = true;
}
onMounted(() => { if (waitForCapture) window.addEventListener("cuepath:programme-capture-ready", startRenderer, { once: true }); });
onBeforeUnmount(() => window.removeEventListener("cuepath:programme-capture-ready", startRenderer));
const buffer = computed(() => revoked.value || closed.value ? null : reachable.value === null ? props.initialBuffer : programmeBuffer.value);
const playableRun = ref("");
watch(buffer, (value) => {
    if (!value || value.run !== playableRun.value) playableRun.value = "";
    if (value?.seconds >= 6) playableRun.value = value.run;
}, { immediate: true });
document.documentElement.classList.add("obs-document");
</script>
<template>
    <main class="obs-output" @click.self="controlsVisible = !controlsVisible" @dblclick="controlsVisible = !controlsVisible">
        <BufferedProgramme v-if="captureReady && buffer && playableRun" :key="playableRun" :muted="locallyMuted" :url="`/output/${token}/buffer/${playableRun}/index.m3u8`" />
        <div v-else-if="buffer" class="buffer-standby">Standby</div>
        <GraphicStage v-else-if="!buffer && state && !closed && !revoked && captureReady"
            :audio="state?.audio"
            :recording-main="recordingMain"
            :recording-feed="recordingFeed"

            :output-token="token"
            :snapshot="state?.snapshot"
            :logo-overlay="state?.logo_overlay"
                :ticker="state?.ticker"
            :background="state?.background"
            :prepared="state?.prepared_media"
            :quiet="locallyMuted"
            :clock-offset="clockOffset"
            :revision="state?.revision"
            :fade="state?.fade_ms ?? 300"
            :reduced="state?.reduced_motion"
            output
        />
        <ReceiverCountdown v-if="closingAt && !closed && !revoked" :deadline="closingAt" :clock-offset="clockOffset" />
        <div v-if="controlsVisible && !waitForCapture" class="receiver-controls" @dblclick.stop>
            <button @click="toggleAudio">{{ locallyMuted ? "Unmute this screen" : "Mute this screen" }}</button>
            <button @click="controlsVisible = false">Close</button>
        </div>
    </main>
</template>

<style scoped>
.receiver-controls { position:fixed; bottom:1rem; right:1rem; display:flex; gap:.5rem; z-index:5; }
.buffer-standby { position: absolute; inset: 0; display: grid; place-items: center; color: white; background: #071225; }
</style>
