<script setup>
import { computed, ref } from "vue";
import { Send } from "lucide-vue-next";
import GraphicStage from "./GraphicStage.vue";
import CuePathGlyph from "./CuePathGlyph.vue";

const props = defineProps({
    target: Number, outputName: String, paired: Boolean, connected: Boolean, revision: Number,
    locked: Boolean, send: Function, reload: Function, sendError: String,
});
const emit = defineEmits(["sent", "page"]);
const dialog = ref(null), asset = ref(null), page = ref(1), feedback = ref("");
const guard = ref(null), reviewRequired = ref(false), working = ref(false);
let opener;
const changed = computed(() => guard.value && (guard.value.expected_operator !== props.target || guard.value.expected_revision !== props.revision));
const background = computed(() => asset.value && ({
    ...asset.value, url: asset.value.source === "r2" ? "/studio/media/assets/" + asset.value.id + "/file" : asset.value.url,
    page: page.value, playing: false, muted: true, fit: "contain", opaque: true,
}));
function open(source, index, trigger) {
    asset.value = source;
    page.value = index + 1;
    opener = trigger;
    feedback.value = "";
    guard.value = { expected_operator: props.target, expected_revision: props.revision };
    reviewRequired.value = false;
    dialog.value.showModal();
}
async function review() {
    if (working.value) return;
    if (guard.value.expected_operator !== props.target) {
        feedback.value = "The output changed. Close this preview and choose the file again.";
        return;
    }
    working.value = true;
    try {
        const latest = await props.reload(asset.value.id);
        if (!latest || latest.group_id !== asset.value.group_id) {
            feedback.value = "The asset has moved or is unavailable. Select it again in the Library.";
            return;
        }
        asset.value = latest;
        page.value = Math.min(page.value, latest.metadata?.pages || 1);
        emit("page", page.value - 1);
        guard.value = { expected_operator: props.target, expected_revision: props.revision };
        reviewRequired.value = false;
        feedback.value = "";
    } finally { working.value = false; }
}
async function send() {
    if (props.locked || working.value || changed.value || reviewRequired.value) return;
    working.value = true;
    try {
        const sent = await props.send("media", {
            ...guard.value, asset_id: asset.value.id, asset_version: asset.value.version, index: page.value - 1,
            ...(asset.value.kind === "image" ? { image_group_id: asset.value.group_id } : {}),
        });
        if (sent) {
            opener = null;
            dialog.value.close();
            emit("sent");
        } else {
            feedback.value = props.sendError || "Live changed. Review before sending.";
            reviewRequired.value = true;
        }
    } finally { working.value = false; }
}
function closed() {
    if (opener?.isConnected) opener.focus({ preventScroll: true });
    asset.value = null;
}
defineExpose({ open });
</script>
<template>
    <dialog ref="dialog" aria-labelledby="remote-asset-title" @close="closed" @cancel="working && $event.preventDefault()">
        <header>
            <h2 id="remote-asset-title"><CuePathGlyph v-if="asset?.kind === 'pdf'" name="file" :size="18" />Private preview</h2>
            <div class="actions">
                <button class="send" :disabled="locked || working || changed || reviewRequired" @click="send"><Send :size="16" />Send to Live</button>
                <button autofocus :disabled="working" @click="dialog.close()">Close</button>
            </div>
        </header>
        <p>{{ paired ? 'Paired' : 'Your output' }} · {{ outputName }} · {{ connected ? 'Connected' : 'Connection lost' }}</p>
        <p><strong>{{ asset?.title }}</strong></p>
        <label v-if="asset?.metadata?.pages > 1">Page
            <select aria-label="Page" v-model.number="page" :disabled="working" @change="emit('page', page - 1)"><option v-for="n in asset.metadata.pages" :key="n" :value="n">{{ n }}</option></select>
        </label>
        <GraphicStage v-if="background" :background="background" revision="asset-preview" fit quiet reduced />
        <p v-if="feedback || changed" role="alert">{{ feedback || 'Live changed. Review before sending.' }}</p>
        <button v-if="changed || reviewRequired" :disabled="locked || working" @click="review">Review current output</button>
    </dialog>
</template>
<style scoped>
dialog { width:min(92vw,640px); max-height:90dvh; overflow:auto; padding:16px; border:1px solid var(--cp-border,var(--cuepath-periwinkle)); border-radius:8px; color:var(--cp-ink,var(--cuepath-white)); background:var(--cp-surface,var(--cuepath-navy)); }
dialog::backdrop { background:rgb(0 0 0 / 65%); }
header,.actions,h2 { display:flex; align-items:center; flex-wrap:wrap; gap:8px; }
header { justify-content:space-between; }
h2 { font-size:1.15rem; }
p { margin-block:10px; overflow-wrap:anywhere; }
button,select { min-height:44px; border:1px solid var(--cp-border,var(--cuepath-periwinkle)); border-radius:5px; background:var(--cp-soft,var(--cuepath-navy)); color:var(--cp-ink,var(--cuepath-white)); padding:6px 12px; }
button { display:inline-flex; align-items:center; justify-content:center; gap:6px; }
button.send { background:var(--cuepath-lime); color:var(--cuepath-black); }
button:focus-visible,select:focus-visible { outline:3px solid var(--cp-ok,var(--cuepath-lime)); outline-offset:2px; }
label { display:grid; gap:4px; margin-block:8px; }
</style>
