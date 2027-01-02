<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from "vue";
import { Send } from "lucide-vue-next";
import SearchPicker from "./SearchPicker.vue";
import GraphicStage from "./GraphicStage.vue";
import BibleAttribution from "./BibleAttribution.vue";
import { api } from "../lib/api";
import { bibleSlides, verseLabel } from "../lib/bibleSlides";
import { trackBibleView } from "../lib/bibleTracking";

const props = defineProps({
    locked: Boolean, config: Object, editions: Array, operator: Number, revision: Number,
    outputLabel: String, status: String, command: Function, sendError: String,
});
const emit = defineEmits(["location"]);
const translations = ref([]), books = ref([]), passages = ref([]);
const translation = ref(""), book = ref(""), chapter = ref(""), verse = ref(null);
const loading = ref(false), error = ref("");
let initial = new URLSearchParams(location.search);
let request;

const rightCode = computed(() => props.editions?.[1]);
const editionName = code => translations.value.find(entry => entry.code === code)?.name ?? code;
const chapters = computed(() => books.value.find(entry => entry.id === book.value)?.chapters ?? []);
const translationOptions = computed(() => translations.value.map(entry => ({
    id: entry.code, name: `${entry.name} (${entry.label || entry.code})`,
})));
const chapterOptions = computed(() => chapters.value.map(entry => ({ id: entry.id, name: String(entry.number) })));
const verseOptions = computed(() => {
    const numbers = new Map();
    for (const result of passages.value) {
        for (const entry of result.passage?.verses || []) {
            if (!numbers.has(entry.number)) numbers.set(entry.number, { id: String(entry.number), name: verseLabel(entry) });
        }
    }
    return [...numbers.values()].sort((a, b) => Number(a.id) - Number(b.id));
});
const locationFields = computed(() => verse.value == null ? null : {
    translation: translation.value, book: book.value, chapter: chapter.value, verse: verse.value,
    ...(rightCode.value ? { second_translation: rightCode.value } : {}),
});
watch(locationFields, fields => emit("location", fields));
const reference = computed(() => {
    const passage = passages.value.find(result => result.passage)?.passage;
    const name = passage?.reference ?? chapter.value.replace(".", " ");
    return verse.value == null ? name : `${name}:${verse.value}`;
});
const columns = computed(() => passages.value.map(({ code, passage, missing }) => ({
    code, passage, missing, entry: passage?.verses?.find(row => row.number === verse.value),
})));
const mismatch = computed(() => columns.value.length === 2 && columns.value.every(c => c.entry) &&
    columns.value[0].entry.end !== columns.value[1].entry.end);
const snapshot = computed(() => {
    if (loading.value || error.value || !columns.value.length || mismatch.value || !columns.value.every(c => c.entry)) return null;
    const [left, right] = columns.value;
    return bibleSlides(left.passage, [verse.value], props.config || {}, left.passage.edition || left.code, [],
        right ? { passage: right.passage, label: right.passage.edition || right.code } : null)[0];
});

async function load(wantedVerse = null) {
    request?.abort();
    const controller = new AbortController();
    request = controller;
    const signal = controller.signal;
    const get = path => api("/studio/bible/" + path, "GET", null, { signal });
    loading.value = true;
    error.value = "";
    passages.value = [];
    verse.value = null;
    try {
        if (!translations.value.length) {
            const result = await get("translations");
            if (signal.aborted) return;
            translations.value = result;
        }
        const prepared = props.editions?.[0];
        if (!translation.value) {
            translation.value = prepared ?? (translations.value.find(row => row.code === initial?.get("translation")) ?? translations.value[0])?.code;
        }
        if (!translation.value) throw new Error("No Bible translations are available.");
        const codes = rightCode.value ? [translation.value, rightCode.value] : [translation.value];
        if (!books.value.length) {
            const catalogues = await Promise.all(codes.map(async code => {
                try {
                    return await get("books?" + new URLSearchParams({ translation: code }));
                } catch {
                    throw new Error("Could not load the books in " + editionName(code) + ". Retry the lookup.");
                }
            }));
            if (signal.aborted) return;
            const available = new Map();
            for (const catalogue of catalogues) {
                for (const entry of catalogue) {
                    const previous = available.get(entry.id);
                    if (!previous) available.set(entry.id, { ...entry, chapters: [...entry.chapters] });
                    else {
                        const ids = new Set(previous.chapters.map(c => c.id));
                        previous.chapters.push(...entry.chapters.filter(c => !ids.has(c.id)));
                        previous.chapters.sort((a, b) => a.number - b.number);
                    }
                }
            }
            books.value = [...available.values()];
            book.value = book.value || initial?.get("book") || books.value[0]?.id || "";
        }
        if (!chapter.value) chapter.value = initial?.get("chapter") || chapters.value[0]?.id || "";
        if (!chapter.value) throw new Error("No chapters are available in " + editionName(translation.value) + ".");
        const desired = wantedVerse ?? (initial?.get("verse") ? Number(initial.get("verse")) : null);
        const results = await Promise.all(codes.map(async code => {
            try {
                const passage = await get("chapter?" + new URLSearchParams({ translation: code, book: book.value, chapter: chapter.value }));
                if (!Array.isArray(passage?.verses) || !passage.reference) throw new Error("Incomplete passage");
                return { code, passage };
            } catch (e) {
                if (e.status === 422 || e.status === 404) return { code, missing: true };
                throw new Error(`Could not load ${chapter.value.replace(".", " ")} in ${editionName(code)}. Retry the lookup.`);
            }
        }));
        if (signal.aborted) return;
        passages.value = results;
        for (const result of results) if (result.passage) trackBibleView(result.passage.fums_token);
        verse.value = desired ?? (verseOptions.value.length ? Number(verseOptions.value[0].id) : null);
        initial = null;
    } catch (e) {
        if (!signal.aborted) error.value = e.message;
    } finally {
        if (!signal.aborted) loading.value = false;
    }
}
function changeTranslation() {
    books.value = [];
    book.value = "";
    changeBook();
}
function changeBook() {
    initial = null;
    chapter.value = "";
    load();
}
watch([() => props.operator, () => props.editions?.join("|")], () => {
    const wanted = verse.value;
    translation.value = props.editions?.[0] || "";
    books.value = [];
    load(wanted);
}, { immediate: true });
onBeforeUnmount(() => request?.abort());

const dialog = ref(null), preview = ref(null);
function selectedFields() {
    return { ...locationFields.value, expected_operator: props.operator, expected_revision: props.revision };
}
function sendSelected() {
    if (snapshot.value && locationFields.value && !props.locked) return props.command("bible", selectedFields());
}
async function openPreview() {
    if (!snapshot.value || !locationFields.value) return;
    preview.value = {
        snapshot: snapshot.value, columns: columns.value, reference: reference.value, output: props.outputLabel,
        fields: selectedFields(),
    };
    await nextTick();
    dialog.value?.showModal();
}
const needsReview = computed(() => preview.value && (
    preview.value.fields.expected_operator !== props.operator || preview.value.fields.expected_revision !== props.revision ||
    (preview.value.fields.second_translation ?? null) !== (rightCode.value ?? null) ||
    (rightCode.value && preview.value.fields.translation !== props.editions?.[0])
));
async function sendPreview() {
    if (!preview.value || props.locked || needsReview.value) return;
    if (await props.command("bible", preview.value.fields)) dialog.value?.close();
}
</script>

<template>
    <section class="bible-picker" aria-label="Bible passage">
        <p v-if="rightCode" class="prepared-editions">Left · {{ editionName(translation) }}<br>Right · {{ editionName(rightCode) }}</p>
        <SearchPicker v-else id="companion-translation" label="Translation" placeholder="Search translations"
            :options="translationOptions" :model-value="translation" :disabled="loading" menu-target=".companion-page"
            @update:model-value="translation = $event; changeTranslation()" />
        <SearchPicker id="companion-book" label="Book" placeholder="Search books"
            :options="books" :model-value="book" :disabled="loading" menu-target=".companion-page"
            @update:model-value="book = $event; changeBook()" />
        <SearchPicker id="companion-chapter" label="Chapter" placeholder="Search chapters"
            :options="chapterOptions" :model-value="chapter" :disabled="loading" menu-target=".companion-page"
            @update:model-value="chapter = $event; load()" />
        <SearchPicker id="companion-verse" label="Verse" placeholder="Search verses"
            :options="verseOptions" :model-value="String(verse ?? '')" :disabled="loading || !verseOptions.length" menu-target=".companion-page"
            @update:model-value="verse = Number($event)" />
        <p v-if="loading" role="status">Loading passage…</p>
        <div v-else-if="error" role="alert">{{ error }} <button @click="load()">Retry</button></div>
        <article v-else-if="columns.length" class="companion-selection">
            <h2>{{ reference }}</h2>
            <div class="bible-reading" :class="{ bilingual: rightCode }">
                <section v-for="(column, i) in columns" :key="column.code">
                    <strong>{{ rightCode ? (i ? 'Right · ' : 'Left · ') : '' }}{{ editionName(column.code) }}</strong>
                    <p v-if="column.entry">{{ column.entry.text }}</p>
                    <p v-else role="status">{{ reference }} is unavailable in {{ editionName(column.code) }}.</p>
                    <small v-if="column.passage"><BibleAttribution :credit="column.passage" /></small>
                </section>
            </div>
            <p v-if="mismatch" role="status">{{ reference }} covers a different verse range in {{ editionName(rightCode) }}. Select a matching verse.</p>
            <div class="selection-actions">
                <button class="preview-passage" :disabled="!snapshot" @click="openPreview">Preview passage</button>
                <button type="button" class="companion-primary" :disabled="locked || !snapshot || !locationFields"
                    @click="sendSelected"><Send :size="15" />Send Live</button>
            </div>
        </article>
        <dialog ref="dialog" aria-labelledby="bible-preview-title" @close="preview = null">
            <template v-if="preview">
                <header><strong id="bible-preview-title">Private preview · {{ preview.reference }}</strong>
                    <div class="preview-actions">
                        <button :disabled="locked || needsReview" @click="sendPreview"><Send :size="16" /> Send to Live</button>
                        <button autofocus @click="dialog.close()">Close</button>
                    </div>
                </header>
                <p>{{ preview.output }} · {{ status }}</p>
                <GraphicStage :snapshot="preview.snapshot" revision="preview" fit reduced />
                <div v-if="preview.columns.length === 2" class="bible-reading bilingual">
                    <section v-for="(column, i) in preview.columns" :key="column.code">
                        <strong>{{ i ? 'Right' : 'Left' }} · {{ editionName(column.code) }}</strong>
                        <p>{{ column.entry.text }}</p><small><BibleAttribution :credit="column.passage" /></small>
                    </section>
                </div>
                <p v-if="needsReview" role="alert">Live changed. Close this preview and review the passage before sending.</p>
                <p v-else-if="sendError" role="alert">{{ sendError }}</p>
            </template>
        </dialog>
    </section>
</template>
<style scoped>
.bible-picker :deep(.search-picker) { margin-block: 16px; }
.bible-picker :deep(.search-picker label) { color: inherit; margin: 0; font-size: 13px; }
.bible-picker :deep(.search-input input) {
    min-height: 46px;
    border-color: var(--cp-border, #5673a4);
    background: var(--cp-surface, #0b1b3c);
    color: var(--cp-ink, #e5e9ff);
}
.bible-picker button { min-height:44px; padding:6px 12px; }
.bible-reading { display:grid; gap:12px; margin-block:12px; }
.bible-reading section { min-width:0; overflow-wrap:anywhere; }
.bible-reading p { margin-block:4px; }
@media (min-width: 620px) { .bible-reading.bilingual { grid-template-columns:repeat(2,minmax(0,1fr)); } }
dialog { box-sizing:border-box; margin:auto; width:min(48rem,92vw); max-height:88dvh; overflow:auto; background:var(--cp-surface,#112244); color:var(--cp-ink,white); border:1px solid var(--cp-border,#8594ba); border-radius:10px; padding:12px; }
dialog::backdrop { background:#000a; }
dialog header, .preview-actions { display:flex; align-items:center; gap:8px; }
dialog header { flex-wrap:wrap; justify-content:space-between; }
.preview-actions button, .preview-passage { display:inline-flex; align-items:center; gap:6px; background:var(--cp-soft,#1c3261); border:1px solid var(--cp-border,#53688e); color:inherit; border-radius:5px; }
</style>
