<script setup>
import { computed, ref } from "vue";
import { api } from "../lib/api";
import GraphicStage from "./GraphicStage.vue";
import CuePathGlyph from "./CuePathGlyph.vue";

const props = defineProps({
    item: Object, index: Number, operator: Number, target: String, studioHref: String, connected: Boolean,
    live: Object, locked: Boolean, error: String, send: Function, reload: Function,
});
const emit = defineEmits(["saved"]);
const dialog = ref(null), source = ref(null), index = ref(0), guard = ref(null);
const editing = ref(false), saving = ref(false), feedback = ref(""), conflict = ref(false);
const text = ref(""), role = ref("");
const lower = computed(() => source.value?.kind === "lower_third");
const song = computed(() => source.value?.kind === "song");
const entry = computed(() => lower.value ? source.value.people[index.value]
    : song.value ? source.value.sections[index.value - 1] : source.value?.excerpts[index.value]);
const stage = computed(() => {
    if (!source.value) return null;
    const item = source.value;
    if (lower.value) return { ...item.config, ...entry.value, kind: item.kind };
    return { ...item.config, kind: item.kind, body: song.value ? entry.value?.text ?? item.title : entry.value?.body,
        reference: song.value ? index.value ? "" : item.artist : entry.value?.reference };
});
const changed = computed(() => guard.value && (guard.value.expected_operator !== props.operator || guard.value.expected_revision !== props.live?.revision));
function review() {
    guard.value = { expected_operator: props.operator, expected_revision: props.live?.revision };
}
function open() {
    source.value = props.item;
    index.value = props.index;
    review();
    editing.value = false;
    conflict.value = false;
    feedback.value = "";
    dialog.value.showModal();
}
function edit() {
    text.value = entry.value?.name ?? entry.value?.text ?? entry.value?.body ?? "";
    role.value = entry.value?.subtitle ?? "";
    feedback.value = "";
    editing.value = true;
}
async function save() {
    if (saving.value || props.locked) return;
    saving.value = true;
    try {
        const saved = await api('/studio/companion/items/' + source.value.id + '/entry', "PATCH", {
            version: source.value.version, index: index.value,
            ...(lower.value ? { name: text.value, subtitle: role.value } : song.value ? { text: text.value } : { body: text.value }),
        });
        emit("saved", saved);
        source.value = saved;
        editing.value = false;
        feedback.value = "Saved to library. Live is unchanged.";
    } catch (e) {
        feedback.value = e.message;
        conflict.value = e.status === 409;
    } finally { saving.value = false; }
}
async function reviewSaved() {
    const latest = await props.reload(source.value.id);
    if (!latest) { feedback.value = "The saved item is unavailable."; return; }
    const entries = lower.value ? latest.people : song.value ? latest.sections : latest.excerpts;
    const previous = entry.value;
    const nextIndex = previous?.id ? entries.findIndex(row => row.id === previous.id) : index.value - (song.value ? 1 : 0);
    if (!entries[nextIndex] || (!previous?.id && latest.version !== source.value.version && editing.value)) {
        feedback.value = "The entry changed. Copy your correction and reopen the intended entry.";
        return;
    }
    index.value = nextIndex + (song.value ? 1 : 0);
    source.value = latest;
    conflict.value = false;
    feedback.value = "Latest saved version shown. Review your correction before saving.";
    review();
}
async function take() {
    if (editing.value || props.locked || changed.value || conflict.value) return;
    if (await props.send(lower.value ? "lower_third" : "item", { ...guard.value, item_id: source.value.id, index: index.value, item_version: source.value.version })) {
        dialog.value?.close();
    } else if (!changed.value) {
        conflict.value = true;
    }
}
</script>
<template>
    <button class="companion-upload" type="button" aria-haspopup="dialog" @click="open">Preview</button>
    <dialog ref="dialog" aria-labelledby="remote-cue-title" @cancel="saving && $event.preventDefault()">
        <header>
            <h2 id="remote-cue-title"><CuePathGlyph v-if="source" :name="source.kind" :size="18" /> Private preview</h2>
            <div class="actions">
                <button :disabled="locked || editing || saving || changed || conflict" @click="take">Send to Live</button>
                <button :disabled="saving" @click="dialog.close()">Close</button>
            </div>
        </header>
        <p>{{ target }} · {{ connected ? "Connected" : "Connection lost. Live controls paused." }}</p>
        <GraphicStage v-if="stage" :snapshot="stage" :background="lower ? live?.background : null" revision="preview" fit reduced />
        <p v-if="lower && live?.snapshot?.kind === 'lower_third'">On air · {{ live.snapshot.name }}</p>
        <p v-else-if="lower && live?.snapshot">Sending replaces the current {{ live.snapshot.kind }} text on air.</p>
        <p v-if="!source?.can_edit">You can control this output. Editing requires workspace access.</p>
        <form v-if="editing" @submit.prevent="save">
            <label v-if="lower">Name<input v-model="text" required maxlength="90" /></label>
            <label v-if="lower">Role<input v-model="role" maxlength="150" /></label>
            <label v-else>{{ song ? 'Lyric section' : 'Excerpt' }}<textarea v-model="text" required maxlength="1200" rows="5"></textarea></label>
            <div class="actions">
                <button :disabled="saving || locked || conflict || !text.trim()">Save changes</button>
                <button type="button" :disabled="saving" @click="editing = false">Cancel</button>
            </div>
        </form>
        <button v-else-if="source?.can_edit && entry" :disabled="locked" @click="edit">{{ lower ? 'Edit details' : 'Edit text' }}</button>
        <a v-if="!editing" :href="studioHref">Edit in Studio</a>
        <p role="status">{{ feedback }}</p>
        <p v-if="error" role="alert">{{ error }}</p>
        <button v-if="conflict" :disabled="locked || saving" @click="reviewSaved">Review saved version</button>
        <div v-if="changed" role="status">
            Live changed. Review before sending.
            <button :disabled="locked || saving || guard.expected_operator !== operator" @click="review">Review current output</button>
        </div>
    </dialog>
</template>
<style scoped>
dialog { margin:auto; width:min(42rem,94vw); max-height:90dvh; overflow:auto; border:1px solid var(--cp-border,#5673a4); border-radius:10px; padding:16px; background:var(--cp-surface,#112244); color:var(--cp-ink,white); }
dialog::backdrop { background:#000a; }
header,.actions,h2 { display:flex; align-items:center; flex-wrap:wrap; gap:8px; }
header { justify-content:space-between; }
button { min-height:44px; border:1px solid var(--cp-border,#5673a4); border-radius:6px; background:var(--cp-soft,#1c3261); color:inherit; padding:6px 12px; }
button:disabled { opacity:.5; }
input,textarea { display:block; width:100%; background:var(--cp-page,#0a1732); color:inherit; border:1px solid var(--cp-border,#5673a4); border-radius:6px; padding:8px; font:inherit; }
a { display:inline-flex; align-items:center; min-height:44px; padding:6px 12px; text-decoration:underline; }
label,p { display:block; margin:10px 0; }
</style>
