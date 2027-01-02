<script setup>
import { computed, inject, ref, watch } from "vue";
import { Check, Circle, CircleDot, Radio, Save } from "lucide-vue-next";

const stream = inject("streamControls");
const recorder = inject("recorderControls");
const streamStopped = ref(false);
const saved = ref(false);

function briefly(flag, onCleanup) {
    flag.value = true;
    const timeout = setTimeout(() => { flag.value = false; }, 3000);
    onCleanup(() => {
        clearTimeout(timeout);
        flag.value = false;
    });
}
watch(() => stream.value?.status, (status, previous, onCleanup) => {
    if (status === "Stopped" && ["Streaming", "Stopping", "Connecting", "Disconnected · reconnecting"].includes(previous)) briefly(streamStopped, onCleanup);
});
watch(() => recorder.value?.status, (status, previous, onCleanup) => {
    if (status === "Saved" && previous) briefly(saved, onCleanup);
});
const streamLabel = computed(() => {
    const status = stream.value?.status;
    if (status === "Stopped") return streamStopped.value ? "Streaming stopped" : "Start Streaming";
    return status;
});
const recordLabel = computed(() => {
    const status = recorder.value?.status;
    if (status === "Saved") return saved.value ? "Saved" : "Start Recording";
    if (status === "Stopped") return "Start Recording";
    if (status === "Saving…") return "Saving recording…";
    if (status === "Unavailable") return "Recorder unavailable";
    return status;
});
</script>
<template>
    <div v-if="stream" class="production-controls" role="group" aria-label="Production controls">
        <button type="button" :disabled="!stream.canToggle" @click="stream.toggle"
            :title="stream.active ? 'Stop Streaming' : 'Start Streaming'">
            <Radio :size="15" aria-hidden="true" :class="{ success: stream.status === 'Streaming', warning: stream.active && stream.status !== 'Streaming', danger: stream.status === 'Stream failed' || stream.status === 'Disconnected' }" />
            {{ streamLabel }}
        </button>
        <button v-if="recorder" type="button" :disabled="!recorder.canToggle" @click="recorder.toggle"
            :title="recorder.active ? 'Stop Recording' : 'Start Recording'">
            <component :is="recorder.active ? CircleDot : saved ? Check : recorder.status === 'Saving…' ? Save : Circle" :size="15" aria-hidden="true"
                :class="{ danger: recorder.active || recorder.status === 'Interrupted', success: saved, warning: ['Starting…','Saving…','Choosing folder…'].includes(recorder.status) }" />
            {{ recordLabel }}
        </button>
        <span v-if="stream.error" role="alert">{{ stream.error }}</span>
    </div>
</template>
<style scoped>
.production-controls { display:flex; flex-wrap:wrap; align-items:center; flex:none; gap:6px; padding:5px 8px; border-bottom:1px solid var(--ui-border); }
.production-controls button { display:inline-flex; align-items:center; justify-content:center; flex:1 1 auto; gap:6px; padding:0 8px; min-height:28px; border:0; border-radius:4px; background:transparent; color:var(--ui-ink); font-weight:600; font-size:12px; font-variant-numeric:tabular-nums; }
.production-controls button:hover:enabled { background:var(--ui-inset); }
.production-controls button:focus-visible { outline:2px solid var(--ui-focus); outline-offset:-2px; }
.production-controls svg { color:var(--ui-muted); }
.production-controls .success { color:#259452; }
.production-controls .danger { color:#de424e; }
.production-controls .warning { color:#b97b13; }
.production-controls [role=alert] { flex-basis:100%; }
</style>
