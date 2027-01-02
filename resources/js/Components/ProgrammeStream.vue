<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import { Radio } from "lucide-vue-next";
import StudioPopover from "./StudioPopover.vue";
import { api } from "../lib/api";

const settings = ref(null);
const online = ref(navigator.onLine);
const state = ref(null);
const profile = ref("720p30");
const title = ref("CuePath Programme");
const busy = ref(false);
const statusError = ref(false);
const actionError = ref("");
const labels = {
    connecting: "Connecting", sending: "Streaming", reconnecting: "Reconnecting",
    stopping: "Stopping", unconfirmed: "Status unconfirmed", failed: "Stream failed",
};
const active = computed(() => state.value && !["idle", "ended", "failed"].includes(state.value.status));
const trigger = computed(() => statusError.value ? "Stream" : active.value ? labels[state.value.status] || "Stream" : "Stream");
const description = computed(() => {
    if (statusError.value) return "Streaming status unavailable.";
    if (!state.value) return "Checking availability…";
    if (labels[state.value.status]) return labels[state.value.status];
    return state.value.configured ? "Ready to stream" : "";
});
const streamStatus = computed(() => {
    if (!online.value) return "Disconnected";
    if (statusError.value) return "Status unavailable";
    if (!state.value) return "Checking…";
    if (state.value.status === "reconnecting") return "Disconnected · reconnecting";
    if (["ended", "idle"].includes(state.value.status)) return "Stopped";
    return labels[state.value.status] ?? "Status unknown";
});
const canToggle = computed(() => online.value && !busy.value && !!state.value && !statusError.value &&
    !["connecting", "stopping", "unconfirmed"].includes(state.value.status));
function toggle() {
    if (!canToggle.value) return;
    if (!active.value && (!state.value.channel || !state.value.configured || !title.value.trim())) {
        settings.value?.show();
        return;
    }
    return control(!active.value);
}
defineExpose({ status: streamStatus, active, canToggle, toggle, error: actionError });
function connectionChanged() {
    online.value = navigator.onLine;
    if (online.value) {
        statusError.value = true;
        refresh();
    }
}
let poll, timer, disposed = false;
async function refresh() {
    if (disposed || busy.value || poll || document.hidden) return;
    const request = new AbortController();
    poll = request;
    try {
        const result = await api("/studio/output/stream", "GET", null, {
            signal: AbortSignal.any([request.signal, AbortSignal.timeout(8000)]),
        });
        if (poll === request) {
            state.value = result;
            statusError.value = false;
        }
    } catch {
        if (poll === request) statusError.value = true;
    } finally {
        if (poll === request) poll = null;
    }
}
async function control(start) {
    if (busy.value) return;
    poll?.abort();
    poll = null;
    busy.value = true;
    actionError.value = "";
    try {
        state.value = await api("/studio/output/stream", start ? "POST" : "DELETE", start
            ? { destination: "youtube", profile: profile.value, title: title.value.trim() }
            : undefined);
        statusError.value = false;
    } catch (error) {
        actionError.value = error.message;
    } finally {
        busy.value = false;
        await refresh();
    }
}
onMounted(() => {
    refresh();
    window.addEventListener("online", connectionChanged);
    window.addEventListener("offline", connectionChanged);
    timer = setInterval(refresh, 10000);
    document.addEventListener("visibilitychange", refresh);
});
onBeforeUnmount(() => {
    window.removeEventListener("online", connectionChanged);
    window.removeEventListener("offline", connectionChanged);
    disposed = true;
    poll?.abort();
    poll = null;
    clearInterval(timer);
    document.removeEventListener("visibilitychange", refresh);
});
</script>
<template>
    <div class="programme-stream">
        <StudioPopover ref="settings" :label="trigger" button-class="secondary stream-trigger" align-end heading @opened="refresh">
            <template #trigger>
                <Radio :size="17" aria-hidden="true" />{{ trigger }}
                <span v-if="trigger === 'Streaming'" class="sending-dot" aria-hidden="true"></span>
            </template>
            <section class="youtube-destination" aria-label="YouTube streaming">
                <component :is="active ? 'div' : 'a'" class="destination-row youtube-choice"
                    :href="active ? undefined : '/studio/youtube/connect'"
                    :target="active ? undefined : '_blank'" :rel="active ? undefined : 'noopener'">
                    <svg class="youtube-icon" viewBox="0 0 32 24" aria-hidden="true"><rect x="1" y="2" width="30" height="20" rx="6" fill="#c00"/><path d="m13 7 9 5-9 5z" fill="white"/></svg>
                    <strong>YouTube</strong>
                    <span v-if="!active">{{ state?.channel ? "Change channel" : "Connect with Google" }}</span>
                </component>
                <p v-if="description" role="status">{{ description }}</p>
                <form v-if="state?.channel && !active" @submit.prevent="control(true)">
                    <p>Connected to {{ state.channel }}</p>
                    <label>Broadcast title<input v-model="title" maxlength="100" required /></label>
                    <p>This broadcast will be private on YouTube.</p>
                    <label>Quality<select v-model="profile" :disabled="busy"><option>720p30</option><option>1080p30</option></select></label>
                    <p v-if="state && !state.configured && !statusError" role="status">This workspace’s streaming service needs setup. Contact your workspace administrator.</p>
                    <button class="primary" :disabled="busy || !state?.configured || statusError || !title.trim()">Start YouTube stream</button>
                </form>
                <button v-if="active" class="secondary" :disabled="busy" @click="control(false)">Stop stream</button>
                <p v-if="actionError" role="alert">{{ actionError }}</p>
            </section>
            <div class="destination-row facebook-destination">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="11" fill="currentColor"/><path d="M13.5 22v-8h2.7l.5-3h-3.2V9.4c0-1 .4-1.5 1.6-1.5h1.7V5.3l-2.2-.1c-2.6 0-4.2 1.5-4.2 4.2V11H8v3h2.4v8z" fill="var(--ui-surface)"/></svg>
                <strong>Facebook</strong><span>Coming soon</span>
            </div>
        </StudioPopover>
    </div>
</template>
<style scoped>
.programme-stream { display: inline-flex; }
.programme-stream :deep(.stream-trigger) { display:inline-flex; align-items:center; gap:6px; white-space:nowrap; }
.sending-dot { width:8px; height:8px; border-radius:50%; background:currentColor; }
.destination-row { display:flex; align-items:center; gap:10px; }
.youtube-choice { width:100%; color:inherit; background:transparent; border:0; padding:4px 0; text-align:left; text-decoration:none; }
.youtube-choice span { margin-inline-start:auto; font-size:13px; text-decoration:underline; }
.youtube-icon { width:32px; flex:none; }
.youtube-destination { display:grid; gap:12px; padding:14px; background:var(--ui-inset); border:1px solid var(--ui-border); border-radius:8px; }
.youtube-destination p { margin:0; font-size:13px; }
.youtube-destination form, .youtube-destination label { display:grid; gap:6px; }
.youtube-destination form { gap:12px; }
.youtube-destination input { width:100%; min-height:38px; padding:6px 9px; border:1px solid var(--ui-border); border-radius:5px; color:var(--ui-ink); background:var(--ui-panel); }
.facebook-destination { padding:14px 4px 0; font-size:13px; color:var(--ui-muted); }
.facebook-destination svg { width:20px; }
.facebook-destination span { margin-inline-start:auto; }
</style>
