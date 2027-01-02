<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from "vue";
import { api } from "../lib/api";
import { inspectPdf } from "../lib/pdf";

const props = defineProps({
    destination: Object, target: Number, outputName: String, paired: Boolean,
    maxBytes: Number, mayUpload: Boolean,
    connected: Boolean,
});
const emit = defineEmits(["ready", "preview", "destination"]);
const opened = ref(false);
const input = ref(null), dialog = ref(null), file = ref(null), destination = ref(null);
const stage = ref(""), error = ref(""), progress = ref(null), readyAsset = ref(null);
const uploadBusy = computed(() => ["Checking file", "Uploading", "Processing"].includes(stage.value));
const accept = computed(() => destination.value?.kind === "image" ? "image/jpeg,image/png,image/webp" : "application/pdf");
const sameGroup = computed(() => props.destination?.id === destination.value?.id);

let requestId, transfer, mounted = true;
let reviewedTarget, returnFocus, pickedDestination;
function pick(group, opener) {
    if (uploadBusy.value || !props.mayUpload || !group) return;
    pickedDestination = { group: { id: group.id, kind: group.kind, name: group.name }, target: props.target, opener };
    input.value.accept = group.kind === "image" ? "image/jpeg,image/png,image/webp" : "application/pdf";
    input.value.value = "";
    input.value.click();
}
function picked() {
    const chosen = input.value.files[0];
    if (!chosen || !pickedDestination || props.target !== pickedDestination.target) return;
    const previous = file.value;
    const repeated = previous && destination.value?.id === pickedDestination.group.id &&
        previous.name === chosen.name && previous.size === chosen.size && previous.lastModified === chosen.lastModified;
    destination.value = pickedDestination.group;
    reviewedTarget = pickedDestination.target;
    returnFocus = pickedDestination.opener;
    file.value = chosen;
    if (!repeated) requestId = crypto.randomUUID();
    stage.value = "Selected";
    readyAsset.value = null;
    error.value = "";
    progress.value = null;
    if (!dialog.value.open) dialog.value.showModal();
    opened.value = true;
}
function mime() {
    return file.value.type || ({
        jpg: "image/jpeg", jpeg: "image/jpeg", png: "image/png", webp: "image/webp", pdf: "application/pdf",
    })[file.value.name.split(".").pop().toLowerCase()];
}
async function inspectImage(imageFile) {
    const image = new Image();
    const url = URL.createObjectURL(imageFile);
    try {
        image.src = url;
        await image.decode();
    } catch {
        throw new Error("This image could not be read. Choose a JPEG, PNG or WebP image.");
    } finally {
        URL.revokeObjectURL(url);
    }
}
function transferFile(ticket) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        transfer = xhr;
        xhr.open("PUT", ticket.url);
        xhr.timeout = 30 * 60 * 1000;
        for (const [name, value] of Object.entries(ticket.headers || {}))
            xhr.setRequestHeader(name, Array.isArray(value) ? value.join(",") : value);
        xhr.upload.onprogress = event => {
            if (event.lengthComputable) progress.value = Math.round(event.loaded / event.total * 100);
        };
        xhr.onload = () => xhr.status >= 200 && xhr.status < 300 ? resolve() : reject(new Error("Storage rejected the upload. Retry to request a fresh upload link."));
        xhr.onerror = () => reject(new Error("The upload connection was interrupted. Retry when connected."));
        xhr.ontimeout = () => reject(new Error("The upload timed out. Retry to continue."));
        xhr.onabort = () => reject(new Error("Upload interrupted."));
        xhr.send(file.value);
    });
}
async function start() {
    if (uploadBusy.value || !file.value || !props.mayUpload || !sameGroup.value || reviewedTarget !== props.target) return;
    stage.value = "Checking file";
    error.value = "";
    progress.value = null;
    try {
        const type = mime();
        if (!accept.value.split(",").includes(type))
            throw new Error(destination.value.kind === "file" ? "Choose a finished PDF for this group." : "Choose a JPEG, PNG or WebP image.");
        if (!file.value.size) throw new Error("This file is empty. Choose another file.");
        if (props.maxBytes && file.value.size > props.maxBytes)
            throw new Error("Choose a file up to " + Math.round(props.maxBytes / 1048576) + " MB.");
        const metadata = type === "application/pdf" ? { pages: await inspectPdf(file.value) } : {};
        if (type.startsWith("image/")) await inspectImage(file.value);
        if (metadata.pages > 2000) throw new Error("Choose a PDF with up to 2,000 pages.");
        stage.value = "Uploading";
        const ticket = await api("/studio/media/uploads", "POST", {
            group_id: destination.value.id, upload_request_id: requestId, title: file.value.name.slice(0, 160),
            content_type: type, size: file.value.size,
        }, { signal: AbortSignal.timeout(20000) });
        if (!mounted) return;
        let asset = ticket.asset;
        if (asset.status !== "ready") {
            if (!ticket.transferred) await transferFile(ticket);
            stage.value = "Processing";
            asset = await api("/studio/media/assets/" + asset.id + "/complete", "POST", metadata, { signal: AbortSignal.timeout(30000) });
        }
        if (!mounted) return;
        if (asset.status !== "ready") throw new Error("The asset is still processing. Retry to check its status.");
        readyAsset.value = asset;
        stage.value = "Ready";
        file.value = null;
        if (props.target === reviewedTarget) emit("ready", asset);
        if (dialog.value.open && sameGroup.value && props.target === reviewedTarget) showReady(returnFocus);
    } catch (e) {
        if (mounted) {
            stage.value = "Failed";
            error.value = e.message || "Upload failed. Retry or choose another file.";
        }
    } finally {
        transfer = null;
    }
}
function showReady(opener) {
    if (dialog.value.open) {
        returnFocus = null;
        dialog.value.close();
    }
    stage.value = "";
    emit("preview", readyAsset.value, opener);
}
function reopen(event) {
    returnFocus = event.currentTarget;
    if (readyAsset.value) {
        showReady(returnFocus);
        return;
    }
    emit("destination", destination.value);
    dialog.value.showModal();
    opened.value = true;
}
function onClose() {
    opened.value = false;
    if (!uploadBusy.value && stage.value === "Selected") stage.value = "";
    if (returnFocus?.isConnected) returnFocus.focus({ preventScroll: true });
}
watch(() => props.target, (next, previous) => {
    if (previous != null && next !== previous) dialog.value?.close();
});
watch(sameGroup, same => { if (!same) dialog.value?.close(); });
onBeforeUnmount(() => { mounted = false; transfer?.abort(); });
defineExpose({ pick, uploadBusy });
</script>
<template>
    <div class="remote-upload">
        <input ref="input" type="file" :accept="accept" hidden @change="picked">
        <button v-if="stage && !opened && reviewedTarget === target" type="button" class="resume-upload"
            @click="reopen">{{ stage === 'Ready' ? 'Ready · Preview' : stage }} · {{ readyAsset?.title || file?.name }}</button>
        <dialog ref="dialog" aria-labelledby="remote-upload-heading" @close="onClose">
            <header><h2 id="remote-upload-heading">{{ destination?.kind === 'file' ? 'Upload PDF' : 'Upload image' }}</h2>
                <div class="actions">
                    <button type="button" autofocus @click="dialog.close()">Close</button>
                </div>
            </header>
            <p>{{ paired ? 'Paired' : 'Your output' }} · {{ outputName }} · {{ connected ? 'Connected' : 'Connection lost' }}</p>
            <p><strong>{{ readyAsset?.title || file?.name }}</strong> · {{ destination?.name }}</p>
            <p aria-live="polite">{{ stage }}<template v-if="stage === 'Uploading' && progress != null"> · {{ progress }}%</template></p>
            <progress v-if="stage === 'Uploading'" :value="progress ?? undefined" max="100" aria-label="Upload progress"></progress>
            <p v-if="error" role="alert">{{ error }}</p>
            <div v-if="!readyAsset && !uploadBusy" class="actions">
                <button type="button" :disabled="!mayUpload || !sameGroup || !connected" @click="start">{{ stage === 'Failed' ? 'Retry upload' : 'Upload' }}</button>
                <button type="button" :disabled="!mayUpload || !sameGroup" @click="pick(destination, returnFocus)">Choose another file</button>
            </div>
        </dialog>
    </div>
</template>
<style scoped>
.remote-upload { max-width:720px; margin:auto; }
.resume-upload { margin:8px 18px; max-width:calc(100% - 36px); overflow-wrap:anywhere; }
dialog { width:min(92vw,640px); max-height:90dvh; overflow:auto; padding:16px; border:1px solid var(--cp-border,var(--cuepath-periwinkle)); border-radius:8px; color:var(--cp-ink,var(--cuepath-white)); background:var(--cp-surface,var(--cuepath-navy)); }
dialog::backdrop { background:rgb(0 0 0 / 65%); }
header,.actions { display:flex; align-items:center; flex-wrap:wrap; gap:8px; }
header { justify-content:space-between; }
h2 { font-size:1.15rem; }
p { margin-block:10px; overflow-wrap:anywhere; }
button { min-height:44px; border:1px solid var(--cp-border,var(--cuepath-periwinkle)); border-radius:5px; background:var(--cp-soft,var(--cuepath-navy)); color:var(--cp-ink,var(--cuepath-white)); padding:6px 12px; }
button { display:inline-flex; align-items:center; justify-content:center; gap:6px; }
button:focus-visible { outline:3px solid var(--cp-ok,var(--cuepath-lime)); outline-offset:2px; }
</style>
