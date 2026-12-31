<script setup>
import { computed, ref, watch } from "vue";
import GraphicStage from "./GraphicStage.vue";

const props = defineProps({ cursor: Object, live: Object, items: Array });
const offset = ref(0);
const enlarged = ref(null);
const dialog = ref(null);
const item = computed(() => props.items?.find(row => row.id === props.cursor.id));
const indices = computed(() => {
    const start = props.cursor.index + 1 + offset.value;
    return Array.from({ length: Math.min(6, Math.max(0, props.cursor.count - start)) }, (_, i) => start + i);
});
watch(() => [props.cursor.id, props.cursor.index, props.cursor.revision], (now, old) => {
    if (now.every((value, i) => value === old[i])) return;
    dialog.value?.close();
    offset.value = 0;
});
function stage(index) {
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
    enlarged.value = index;
    dialog.value.showModal();
}
</script>
<template>
    <section v-if="indices.length && (cursor.type === 'media' || item)" class="slide-strip" aria-label="Upcoming slides">
        <strong>Upcoming slides</strong>
        <div class="slide-row">
            <button v-if="offset" @click="offset -= 6">Earlier previews</button>
            <button v-for="index in indices" :key="index" :aria-label="'Preview slide ' + (index + 1)" @click="open(index)">
                <span class="thumbnail" inert aria-hidden="true">
                    <img v-if="cursor.type === 'media' && live.background?.kind === 'slideshow'"
                        :src="live.background.metadata.slides[index]?.url" alt="" :class="{ cover: live.background.fit === 'cover' }">
                    <GraphicStage v-else v-bind="stage(index)" fit quiet reduced />
                </span>
                Slide {{ index + 1 }}
            </button>
            <button v-if="indices.at(-1) + 1 < cursor.count" @click="offset += 6">More previews</button>
        </div>
        <dialog ref="dialog" aria-labelledby="slide-preview-title" @close="enlarged = null">
            <header><strong id="slide-preview-title">Private preview · Slide {{ enlarged + 1 }} of {{ cursor.count }}</strong>
                <button autofocus @click="dialog.close()">Close</button></header>
            <GraphicStage v-if="enlarged !== null" v-bind="stage(enlarged)" fit quiet reduced />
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
.slide-row button {
    flex:0 0 6.5rem; min-width:0; padding:4px; display:grid; align-content:center;
    gap:4px; scroll-snap-align:start; color:inherit; background:#102247;
    border:1px solid #405680; border-radius:5px;
}
.thumbnail {display:block;position:relative;aspect-ratio:16/9;width:100%;overflow:clip;pointer-events:none;}
.thumbnail img {width:100%;height:100%;object-fit:contain;background:#000;}
.thumbnail img.cover {object-fit:cover;}
.thumbnail :deep(.graphic-stage) {position:absolute;inset:0;width:100%;height:100%;overflow:clip;}
.slide-strip dialog { margin:auto; width:min(48rem,92vw); background:#112244; color:white; border:1px solid #8594ba; border-radius:10px; padding:12px; }
.slide-strip dialog::backdrop { background:#000a; }
.slide-strip header { display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; }
</style>
