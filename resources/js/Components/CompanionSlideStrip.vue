<script setup>
import { computed, nextTick, ref } from "vue";
import { Send } from "lucide-vue-next";
import GraphicStage from "./GraphicStage.vue";

const props = defineProps({ cursor: Object, live: Object, items: Array, assets: Array, operator: Number, outputLabel: String, connectionLabel: String, locked: Boolean, send: Function, error: String, notes: Object });
const rowElement = ref(null);
const enlarged = ref(null);
const dialog = ref(null);
const noteDialog = ref(null);
const noteBody = ref(null);
const reading = ref(null);
const positions = new Map();
function sectionAt(index) {
    if (props.cursor?.type === "media" && props.live.background?.kind === "presentation")
        return props.live.background.metadata.slides[index]?.section_id;
}
async function readNote(index) {
    const section = sectionAt(index);
    const key = props.cursor.id + "/" + section;
    reading.value = { index, key, text: props.notes[section] };
    noteDialog.value.showModal();
    await nextTick();
    noteBody.value.scrollTop = positions.get(key) || 0;
}
const item = computed(() => props.items?.find(row => row.id === props.cursor?.id));
function goToLive() {
    const button = rowElement.value?.querySelector('[aria-current="step"]');
    button?.focus({ preventScroll: true });
    button?.scrollIntoView({ block: "nearest", inline: "center" });
}
function stage(index) {
    if (props.cursor.image_ids) {
        const asset = props.assets?.find(image => image.id === props.cursor.image_ids[index]);
        if (!asset) return {};
        return { background: { ...asset, url: asset.source === "r2" ? `/studio/media/assets/${asset.id}/file` : asset.url, fit: "contain" } };
    }
    if (props.cursor.type === "media") {
        const bg = props.live.background;
        if (!bg) return {};
        return { background: { ...bg, playing: false, muted: true, page: index + 1,
            ...(bg.kind === "slideshow" ? { position: index * bg.metadata.interval } : {}) } };
    }
    const row = item.value;
    if (!row) return {};
    let slide;
    if (row.kind === "song") slide = { body: index ? row.sections[index - 1]?.text : row.title, reference: index ? "" : row.artist };
    if (row.kind === "excerpt") slide = row.excerpts[index];
    if (row.kind === "lower_third") slide = row.people[index];
    return { snapshot: { ...props.live.snapshot, ...slide } };
}
function open(index) {
    enlarged.value = { index, count: props.cursor.count, stage: stage(index), guard: {
        expected_revision: props.cursor.revision, expected_operator: props.operator,
        source_type: props.cursor.type, source_id: String(props.cursor.id), index,
    } };
    dialog.value.showModal();
}
async function sendPreview() {
    if (enlarged.value && await props.send("jump", enlarged.value.guard)) dialog.value?.close();
}
</script>
<template>
    <section v-if="enlarged || (cursor?.count && (cursor.type === 'media' || item))" class="slide-strip" aria-label="Slides">
        <header v-if="cursor"><strong>Slides</strong><button @click="goToLive">Go to live slide</button></header>
        <div v-if="cursor" ref="rowElement" class="slide-row">
            <div class="slide-tile" v-for="(_, index) in cursor.count" :key="index">
            <button v-if="notes?.[sectionAt(index)]?.trim()" class="note-trigger" aria-haspopup="dialog" :aria-label="'Read notes for slide ' + (index + 1)" @click="readNote(index)">Notes</button>
            <button :aria-current="index === cursor.index ? 'step' : undefined" :aria-label="'Preview slide ' + (index + 1)" @click="open(index)">
                <span class="thumbnail" inert aria-hidden="true">
                    <img loading="lazy" v-if="cursor.type === 'media' && live.background?.kind === 'slideshow'"
                        :src="live.background.metadata.slides[index]?.url" alt="" :class="{ cover: live.background.fit === 'cover' }">
                    <GraphicStage v-else v-bind="stage(index)" fit quiet reduced />
                </span>
                {{ index === cursor.index ? "Live · Slide" : "Slide" }} {{ index + 1 }}
            </button>
            </div>
        </div>
        <dialog ref="noteDialog" aria-labelledby="note-title" @close="reading = null">
            <header><strong id="note-title">Private notes · Slide {{ (reading?.index ?? 0) + 1 }}</strong>
                <button autofocus @click="noteDialog.close()">Close</button></header>
            <div class="note-body" tabindex="0" ref="noteBody" @scroll="reading && positions.set(reading.key, $event.target.scrollTop)">{{ reading?.text }}</div>
        </dialog>
        <dialog ref="dialog" aria-labelledby="slide-preview-title" @close="enlarged = null">
            <header><strong id="slide-preview-title">Private preview · Slide {{ (enlarged?.index ?? 0) + 1 }} of {{ enlarged?.count }}</strong>
                <div class="preview-actions">
                    <button class="send-preview" :disabled="locked" @click="sendPreview"><Send :size="18" aria-hidden="true" /> Send to Live</button>
                    <button autofocus @click="dialog.close()">Close</button>
                </div>
            </header>
            <p>{{ outputLabel }} · {{ connectionLabel }}</p>
            <GraphicStage v-if="enlarged !== null" v-bind="enlarged.stage" fit quiet reduced />
            <p v-if="error" role="alert">{{ error }}</p>
        </dialog>
    </section>
</template>
<style scoped>
.slide-strip { min-width:0; margin-block:12px; }
.slide-row {
    display:flex; align-items:stretch; gap:8px; padding:6px 2px;
    overflow-x:auto; overflow-y:hidden; overscroll-behavior:contain;
    touch-action:pan-x pinch-zoom; scroll-snap-type:x proximity;
}
.note-body {max-height:65dvh;overflow:auto;overscroll-behavior:contain;white-space:pre-wrap;overflow-wrap:anywhere;font-size:1.15rem;line-height:1.6;}
.slide-tile {flex:0 0 6.5rem;min-width:0;display:flex;flex-direction:column;justify-content:end;gap:4px;}
.slide-row .note-trigger {flex:none;min-height:44px;}
.slide-row button {
    width:100%; min-width:0; padding:4px; display:grid; align-content:center;
    gap:4px; scroll-snap-align:start; color:inherit; background:var(--cp-surface,#102247);
    border:1px solid var(--cp-border,#405680); border-radius:5px;
}
.slide-row button[aria-current="step"] { border:3px solid var(--cp-ok,#b6cc37); font-weight:700; }
.slide-strip header button { min-height:44px;padding:6px 12px; }
.thumbnail {display:block;position:relative;aspect-ratio:16/9;width:100%;overflow:clip;pointer-events:none;}
.thumbnail img {width:100%;height:100%;object-fit:contain;background:#000;}
.thumbnail img.cover {object-fit:cover;}
.thumbnail :deep(.graphic-stage) {position:absolute;inset:0;width:100%;height:100%;overflow:clip;}
.slide-strip dialog { margin:auto; width:min(48rem,92vw); background:var(--cp-surface,#112244); color:var(--cp-ink,white); border:1px solid #8594ba; border-radius:10px; padding:12px; }
.slide-strip dialog::backdrop { background:#000a; }
.slide-strip header { display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; }
.slide-strip dialog header { flex-wrap:wrap; gap:6px 12px; }
.preview-actions { display:flex; align-items:center; gap:8px; margin-inline-start:auto; }
.preview-actions button { display:inline-flex; align-items:center; gap:6px; white-space:nowrap; }
</style>
