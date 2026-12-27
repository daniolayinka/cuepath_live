<script setup>
import { computed, ref, onMounted, onBeforeUnmount, watch } from "vue";
import { api } from "../lib/api";
import {
    recoverRecording,
    interruptedRecordings,
    recordProgramme,
} from "../lib/programme-recording";
const props = defineProps({ allowed: Boolean, enabled: Boolean });
const destination = ref("youtube"),
    profile = ref("720p30"),
    key = ref("");
const state = ref(null),
    error = ref(""),
    busy = ref(false);
const recordingAt = ref(0),
    elapsed = ref(0);
let elapsedTimer;
const recording = ref("idle"),
    notice = ref("");
const panelSection = ref(null);
let popover;
const activeStream = computed(
    () =>
        state.value &&
        !["idle", "ended", "failed"].includes(state.value.status),
);
const statusLabel = computed(() => {
    if (error.value) return error.value;
    if (!state.value) return "Checking streaming service…";
    if (activeStream.value || state.value.status === "failed")
        return state.value.destination + " · " + state.value.status;
    return state.value.configured
        ? "Ready"
        : "Streaming service is not configured.";
});
let recordingRequest,
    stopRecording,
    timer,
    checking = false,
    mounted = true;
const supported = !!window.showDirectoryPicker && !!navigator.locks;
async function status() {
    if (
        !mounted ||
        !props.allowed ||
        busy.value ||
        checking ||
        !popover?.matches(":popover-open")
    )
        return;
    checking = true;
    try {
        state.value = await api("/studio/output/stream");
        error.value = "";
    } catch {
        error.value = "Streaming status unavailable.";
    } finally {
        checking = false;
    }
}
async function control(start) {
    busy.value = true;
    error.value = "";
    try {
        state.value = await api(
            "/studio/output/stream",
            start ? "POST" : "DELETE",
            start
                ? {
                      destination: destination.value,
                      profile: profile.value,
                      stream_key: key.value,
                  }
                : undefined,
        );
        key.value = "";
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
const destinationFolder = ref("");
let parentFolder;
const interrupted = ref([]);
async function prepare() {
    recording.value = "choosing";
    notice.value = "";
    try {
        const parent = await window.showDirectoryPicker({
            id: "cuepath-recordings",
            mode: "readwrite",
        });
        if (!mounted || !props.allowed) return;
        interrupted.value = await interruptedRecordings(parent);
        parentFolder = parent;
        destinationFolder.value = parent.name;
    } catch (error) {
        if (error.name !== "AbortError") notice.value = error.message;
    } finally {
        recording.value = parentFolder ? "ready" : "idle";
    }
}
async function start() {
    recording.value = "starting";
    notice.value = "";
    recordingRequest = new AbortController();
    try {
        const filename = await recordProgramme({
            parent: parentFolder,
            signal: recordingRequest.signal,
            started(stop) {
                stopRecording = stop;
                recording.value = "recording";
                recordingAt.value = Date.now();
                elapsed.value = 0;
                elapsedTimer = setInterval(
                    () =>
                        (elapsed.value = Math.floor(
                            (Date.now() - recordingAt.value) / 1000,
                        )),
                    1000,
                );
            },
        });
        notice.value = "Saved " + filename;
    } catch (error) {
        if (error.name !== "AbortError") notice.value = error.message;
        if (mounted && parentFolder)
            interrupted.value = await interruptedRecordings(parentFolder).catch(
                () => [],
            );
    } finally {
        clearInterval(elapsedTimer);
        stopRecording = null;
        recordingRequest = null;
        recording.value = parentFolder ? "ready" : "idle";
    }
}
async function stop() {
    recording.value = "saving";
    try {
        await stopRecording();
    } catch {
        if (stopRecording) {
            recording.value = "recording";
            notice.value = "Stop was not confirmed. Try again.";
        }
    }
}
async function recover(dir) {
    recording.value = "saving";
    try {
        notice.value =
            "Recovered " + dir.name + "/" + (await recoverRecording(dir));
        interrupted.value = await interruptedRecordings(parentFolder);
    } catch (error) {
        notice.value = error.message;
    } finally {
        recording.value = "ready";
    }
}
function attachPanel() {
    popover?.removeEventListener("toggle", status);
    popover = panelSection.value?.closest("[popover]");
    popover?.addEventListener("toggle", status);
    status();
}
onMounted(attachPanel);
watch(panelSection, attachPanel);
watch(
    () => props.allowed,
    (allowed) => {
        clearInterval(timer);
        if (allowed) {
            status();
            timer = setInterval(status, 10000);
        } else {
            recordingRequest?.abort();
            parentFolder = null;
            destinationFolder.value = "";
            interrupted.value = [];
            recording.value = "idle";
            key.value = "";
            state.value = null;
        }
    },
    { immediate: true },
);
onBeforeUnmount(() => {
    mounted = false;
    popover?.removeEventListener("toggle", status);
    clearInterval(elapsedTimer);
    clearInterval(timer);
    recordingRequest?.abort();
});
</script>
<template>
    <section ref="panelSection" v-if="allowed" class="output-section">
        <h3>Record programme</h3>
        <p v-if="!enabled">
            Programme recording is unavailable on this installation.
        </p>
        <p v-else-if="!supported">
            Local recording requires a desktop browser with folder access.
        </p>
        <template v-else>
            <div v-if="destinationFolder" class="record-folder">
                <span
                    >Save to <strong>{{ destinationFolder }}</strong></span
                >
                <button v-if="recording === 'ready'" @click="prepare">
                    Change folder
                </button>
            </div>
            <button v-if="recording === 'idle'" @click="prepare">
                Choose save folder
            </button>
            <button v-if="recording === 'ready'" class="primary" @click="start">
                Start recording
            </button>
            <button v-if="recording === 'recording'" @click="stop">
                Stop recording
            </button>
            <button
                v-if="recording === 'starting'"
                @click="recordingRequest?.abort()"
            >
                Cancel
            </button>
            <p role="status">
                <template v-if="recording === 'recording'"
                    >Recording · {{ Math.floor(elapsed / 60) }}:{{
                        String(elapsed % 60).padStart(2, "0")
                    }}</template
                >
                <template v-else-if="recording === 'starting'"
                    >Starting recording…</template
                >
                <template v-else-if="recording === 'saving'"
                    >Saving recording…</template
                >
                {{ notice }}
            </p>
            <template v-if="recording === 'ready'">
                <button
                    v-for="dir in interrupted"
                    :key="dir.name"
                    @click="recover(dir)"
                >
                    Recover {{ dir.name }}
                </button>
            </template>
        </template>
    </section>
    <section v-if="allowed" class="output-section">
        <h3>Stream programme</h3>
        <p role="status">{{ statusLabel }}</p>
        <template
            v-if="
                state?.configured &&
                ['idle', 'ended', 'failed'].includes(state.status)
            "
        >
            <label
                >Destination<select v-model="destination" @change="key = ''">
                    <option value="youtube">YouTube</option>
                    <option value="facebook">Facebook</option>
                </select></label
            >
            <label
                >Quality<select v-model="profile">
                    <option>720p30</option>
                    <option>1080p30</option>
                </select></label
            >
            <label
                >Stream key<input
                    type="password"
                    v-model="key"
                    autocomplete="off"
            /></label>
            <button
                class="primary"
                :disabled="busy || !!error || !key.trim()"
                @click="control(true)"
            >
                Start stream
            </button>
        </template>
        <button v-if="activeStream" :disabled="busy" @click="control(false)">
            Stop stream
        </button>
    </section>
</template>
<style scoped>
.record-folder {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    flex-wrap: wrap;
}
.output-section {
    display: grid;
    gap: 9px;
    border-top: 1px solid var(--ui-border);
    padding-top: 12px;
}
.output-section h3,
.output-section p {
    margin: 0;
}
.output-section label {
    display: grid;
    gap: 4px;
}
</style>
