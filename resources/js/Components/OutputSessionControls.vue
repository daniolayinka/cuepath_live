<script setup>
import { ref, onMounted, onBeforeUnmount, watch } from "vue";
import { api } from "../lib/api";

const props = defineProps({ hasLive: Boolean, remoteStatus: Object, remote: Boolean, locked: Boolean, audienceClosed: { type: Boolean, default: null } });
const status = ref(null);
const reviewed = ref(null);
const seconds = ref(null);
const stopStream = ref(false);
const stopRecording = ref(false);
const pending = ref(false);
const message = ref("");
const endpoint = props.remote ? "/studio/companion/output/access" : "/studio/output/access";
let timer;
let disposed = false;

let deadline = null;

function command(action, current, at = deadline) {
    return api(endpoint, "PATCH", {
        action, deadline: at, operator: current.operator, stream: current.stream, recording: current.recording,
        stop_stream: stopStream.value, stop_recording: stopRecording.value,
    });
}
function reset() {
    clearInterval(timer);
    deadline = null;
    seconds.value = null;
    reviewed.value = null;
}
function cancel() {
    if (deadline && reviewed.value) {
        command("cancel", reviewed.value).catch(error => { message.value = error.message; });
    }
    reset();
}
watch(() => props.remoteStatus, value => {
    if (value && reviewed.value && value.operator !== reviewed.value.operator) cancel();
    if (value) status.value = value;
}, { immediate: true });

watch(() => props.audienceClosed, closed => {
    if (closed !== null) status.value = { ...status.value, closed };
});
watch(() => props.locked, locked => { if (locked) cancel(); });
async function refresh() {
    try {
        status.value = await api(endpoint);
    } catch (error) {
        message.value = error.message;
    }
}
async function review() {
    pending.value = true;
    message.value = "";
    try {
        const current = await api(endpoint);
        if (disposed || props.locked) return;
        status.value = current;
        if (current.closed || !current.has_live) return;
        reviewed.value = current;
        stopStream.value = false;
        stopRecording.value = false;
    } catch (error) {
        message.value = error.message;
    } finally {
        pending.value = false;
    }
}
async function apply(action) {
    const current = reviewed.value;
    if (!current || pending.value) return;
    pending.value = true;
    const at = deadline;
    reset();
    try {
        status.value = await command(action, current, at);
        message.value = "";
    } catch (error) {
        message.value = error.message;
        await refresh();
    } finally {
        pending.value = false;
    }
}
async function countdown() {
    const current = reviewed.value;
    if (!current || pending.value || deadline) return;
    pending.value = true;
    try {
        const result = await command("countdown", current);
        if (reviewed.value !== current || disposed || props.locked) {
            await command("cancel", current, result.deadline);
            return;
        }
        deadline = Number(result.deadline);
        const end = performance.now() + deadline - result.server_time;
        const tick = () => {
            seconds.value = Math.max(0, Math.ceil((end - performance.now()) / 1000));
            if (seconds.value === 0) apply("close");
        };
        seconds.value = 5;
        timer = setInterval(tick, 100);
    } catch (error) {
        message.value = error.message;
        reset();
    } finally {
        pending.value = false;
    }
}
onMounted(() => {
    if (!props.remote) refresh();
    window.addEventListener("offline", cancel);
});
onBeforeUnmount(() => {
    disposed = true;
    cancel();
    window.removeEventListener("offline", cancel);
});
</script>
<template>
    <div class="output-session-controls" :class="{ compact: !remote }">
        <button type="button" class="secondary" :disabled="pending || locked || !!reviewed || status?.closed || !(remote ? status?.has_live : hasLive)" @click="review">Close outputs</button>
        <div v-if="reviewed" class="review">
            <p>Close the feed to OBS, TVs and projectors?</p>
            <label v-if="reviewed.stream"><input v-model="stopStream" type="checkbox" :disabled="seconds !== null"> Also stop the livestream</label>
            <label v-if="reviewed.recording"><input v-model="stopRecording" type="checkbox" :disabled="seconds !== null"> Also stop and save the recording</label>
            <p v-if="seconds !== null" role="status">Closing in {{ seconds }}…</p>
            <div>
                <button type="button" @click="cancel">Cancel</button>
                <button v-if="seconds === null" type="button" :disabled="pending" @click="countdown">Start countdown</button>
            </div>
        </div>
        <p v-if="message" class="feedback" role="status">{{ message }}</p>
    </div>
</template>
<style scoped>
.output-session-controls, .review { display:grid; justify-items:start; gap:.5rem; }
.output-session-controls p { margin:0; }
.review label, .review > div { display:flex; align-items:center; gap:.5rem; }
.compact .review, .compact .feedback { position:absolute; top:55px; inset-inline:12px; z-index:1; padding:12px; border:1px solid var(--ui-border); border-radius:6px; background:var(--ui-surface); color:var(--ui-ink); font-size:14px; }
</style>
