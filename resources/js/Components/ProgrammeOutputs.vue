<script setup>
import { computed, ref, onBeforeUnmount, watch } from "vue";
import {
    recoverRecording,
    interruptedRecordings,
    recordProgramme,
} from "../lib/programme-recording";
import { pickRecordingFolder, recordingFolderPreference } from "../lib/recording-folder";
const props = defineProps({ allowed: Boolean, enabled: Boolean, editorId: { type: Number, required: true } });

const outcome = ref("");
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
let savedFolder;
let folderRevision = 0;

const visibleStatus = computed(() => {
    if (!props.allowed || !supported || !props.enabled) return "Unavailable";
    if (recording.value === "recording") {
        return `Recording ${Math.floor(elapsed.value / 60)}:${String(elapsed.value % 60).padStart(2, "0")}`;
    }
    if (recording.value === "choosing") return "Choosing folder…";
    if (recording.value === "starting") return "Starting…";
    if (recording.value === "saving") return "Saving…";
    return outcome.value || "Stopped";
});
const active = computed(() => recording.value === "recording");
const canToggle = computed(() => props.allowed && props.enabled && supported &&
    ["idle", "ready", "recording"].includes(recording.value));
function toggle() {
    if (canToggle.value) return active.value ? stop() : start();
}
defineExpose({ status: visibleStatus, active, canToggle, toggle, notice });
function useFolder(folder, revision) {
    if (!mounted || revision !== folderRevision) return false;
    interrupted.value = [];
    interruptedRecordings(folder).then(found => {
        if (mounted && revision === folderRevision) interrupted.value = found;
    }).catch(() => {
        if (mounted && revision === folderRevision) notice.value = "Could not check this folder for interrupted recordings.";
    });
    parentFolder = folder;
    destinationFolder.value = folder.name;
    recording.value = "ready";
    return true;
}

async function restoreFolder() {
    const revision = ++folderRevision;
    try {
        const folder = await recordingFolderPreference(props.editorId);
        if (!folder || !mounted || revision !== folderRevision) return;
        savedFolder = folder;
        destinationFolder.value = folder.name;
        if (await folder.queryPermission({ mode: "readwrite" }) === "granted") {
            useFolder(folder, revision);
        }
    } catch {
        // Private browsing, revoked grants and removed directories can still use the picker.
    }
}

async function prepare(reconnect = false) {
    const revision = ++folderRevision;
    recording.value = "choosing";
    notice.value = "";
    try {
        let folder;
        if (reconnect && savedFolder) {
            if (await savedFolder.requestPermission({ mode: "readwrite" }) !== "granted") {
                notice.value = "Folder access was declined. Allow access or choose another folder.";
                return;
            }
            folder = savedFolder;
        } else {
            folder = await pickRecordingFolder(props.editorId, parentFolder || savedFolder);
        }
        if (!mounted || revision !== folderRevision || !useFolder(folder, revision)) return;
        savedFolder = folder;
        recordingFolderPreference(props.editorId, folder).catch(() => {
            if (mounted) notice.value = "Folder selected for this session. Your browser could not remember it.";
        });
        return true;
    } catch (error) {
        if (error.name !== "AbortError") notice.value = error.message;
        if (error.name === "NotFoundError") {
            savedFolder = null;
            parentFolder = null;
            destinationFolder.value = "";
        }
    } finally {
        if (mounted && revision === folderRevision && recording.value === "choosing") {
            recording.value = parentFolder ? "ready" : "idle";
        }
    }
}
async function start() {
    if (recording.value === "idle" && !await prepare(!!savedFolder)) return;
    if (recording.value !== "ready" || !parentFolder) return;
    outcome.value = "";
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
        outcome.value = "Saved";
        notice.value = "Saved " + filename;
    } catch (error) {
        outcome.value = error.name === "AbortError" ? "Cancelled" : "Interrupted";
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
        outcome.value = "Saved";
        interrupted.value = await interruptedRecordings(parentFolder);
    } catch (error) {
        outcome.value = "Recovery failed";
        notice.value = error.message;
    } finally {
        recording.value = "ready";
    }
}
watch(() => props.allowed && props.enabled, available => {
    if (available && supported) {
        restoreFolder();
        return;
    }
    folderRevision++;
    savedFolder = null;
    recordingRequest?.abort();
    parentFolder = null;
    destinationFolder.value = "";
    interrupted.value = [];
    recording.value = "idle";
}, { immediate: true });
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
                <button v-if="recording === 'ready' || recording === 'idle'" @click="prepare(false)">
                    Change folder
                </button>
            </div>
            <p v-if="!destinationFolder && recording === 'idle'">The folder picker starts in Movies or Videos on supported devices.</p>
            <button v-if="['idle', 'ready', 'choosing'].includes(recording)" class="primary"
                :disabled="recording === 'choosing'" @click="start">
                {{ recording === 'choosing' ? 'Waiting for folder access…' : 'Start recording' }}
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
