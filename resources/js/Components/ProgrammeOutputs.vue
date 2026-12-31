<script setup>
import { ref, onBeforeUnmount, watch } from "vue";
import {
    recoverRecording,
    interruptedRecordings,
    recordProgramme,
} from "../lib/programme-recording";
const props = defineProps({ allowed: Boolean, enabled: Boolean });
const recordingAt = ref(0),
    elapsed = ref(0);
let elapsedTimer;
const recording = ref("idle"),
    notice = ref("");
let recordingRequest, stopRecording, mounted = true;
const supported = !!window.showDirectoryPicker && !!navigator.locks;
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
watch(() => props.allowed, allowed => {
    if (allowed) return;
    recordingRequest?.abort();
    parentFolder = null;
    destinationFolder.value = "";
    interrupted.value = [];
    recording.value = "idle";
});
onBeforeUnmount(() => {
    mounted = false;
    clearInterval(elapsedTimer);
    recordingRequest?.abort();
});
</script>
<template>
    <details v-if="allowed" class="studio-output-group" name="studio-output">
        <summary>Record programme<span v-if="recording === 'recording'"> · Recording</span></summary>
        <section class="output-section">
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
    </details>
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
