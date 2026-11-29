<script setup>
import { computed, ref, watch, onMounted, onUnmounted } from "vue";
import { BookOpen, Search, RefreshCw } from "lucide-vue-next";
import { api } from "../lib/api";
import { trackBibleView } from "../lib/bibleTracking";
const props = defineProps({ branding: Object, logos: Array, busy: Boolean });
const emit = defineEmits(["preview", "ready"]);
const versions = ref([]),
    books = ref([]),
    translation = ref(""),
    book = ref(""),
    chapter = ref("");
const passage = ref(null),
    selected = ref([]),
    anchor = ref(null),
    query = ref("");
const error = ref(""),
    loading = ref(false),
    previewLoading = ref(false),
    slides = ref([]),
    slideIndex = ref(0),
    tab = ref("verses");
const config = ref({
    layout: "full",
    background: props.branding.background || "#172239",
    foreground: props.branding.foreground || "#FFFFFF",
    accent: props.branding.accent || "#B89A5A",
    logo_id: props.branding.logo_id || null,
    font_size: 86,
});
const filteredBooks = computed(() =>
    books.value.filter((b) =>
        b.name.toLowerCase().includes(query.value.toLowerCase()),
    ),
);
const chapters = computed(
    () => books.value.find((b) => b.id === book.value)?.chapters || [],
);
const ready = computed(
    () =>
        !loading.value &&
        !previewLoading.value &&
        !!slides.value[slideIndex.value],
);
let navigationGeneration = 0,
    previewGeneration = 0,
    timer;
watch(ready, (value) => emit("ready", value), {
    immediate: true,
    flush: "sync",
});
function invalidatePreview() {
    previewGeneration++;
    clearTimeout(timer);
    slides.value = [];
    slideIndex.value = 0;
    previewLoading.value = false;
    emit("preview", null);
}
function resetPassage() {
    invalidatePreview();
    passage.value = null;
    selected.value = [];
    anchor.value = null;
}
async function loadTranslations() {
    const generation = ++navigationGeneration;
    resetPassage();
    loading.value = true;
    error.value = "";
    try {
        const result = await api("/studio/bible/translations");
        if (generation !== navigationGeneration) return;
        versions.value = result;
        if (!result.length)
            throw new Error(
                "No requested translations are enabled for this API account.",
            );
        translation.value = result[0].code;
        await loadBooks();
    } catch (e) {
        if (generation === navigationGeneration) error.value = e.message;
    } finally {
        if (generation === navigationGeneration) loading.value = false;
    }
}
async function loadBooks() {
    const value = translation.value;
    const generation = ++navigationGeneration;
    books.value = [];
    book.value = "";
    chapter.value = "";
    resetPassage();
    if (!value) return;
    loading.value = true;
    error.value = "";
    try {
        const result = await api(
            `/studio/bible/books?translation=${encodeURIComponent(value)}`,
        );
        if (generation !== navigationGeneration) return;
        books.value = result;
        // Keep chapter choice explicit so a new translation never replaces Live.
    } catch (e) {
        if (generation === navigationGeneration) error.value = e.message;
    } finally {
        if (generation === navigationGeneration) loading.value = false;
    }
}
function chooseBook() {
    chapter.value = "";
    resetPassage();
    navigationGeneration++;
    loading.value = false;
}
async function loadChapter() {
    const value = chapter.value;
    const generation = ++navigationGeneration;
    resetPassage();
    if (!value) {
        loading.value = false;
        return;
    }
    loading.value = true;
    error.value = "";
    try {
        const result = await api(
            `/studio/bible/chapter?${new URLSearchParams({ translation: translation.value, book: book.value, chapter: value })}`,
        );
        if (generation !== navigationGeneration) return;
        passage.value = result;
        trackBibleView(result.fums_token);
    } catch (e) {
        if (generation === navigationGeneration) error.value = e.message;
    } finally {
        if (generation === navigationGeneration) loading.value = false;
    }
}
function selectVerse(number, event) {
    if (props.busy) return;
    if (event.shiftKey && anchor.value !== null) {
        const low = Math.min(anchor.value, number),
            high = Math.max(anchor.value, number);
        const range = passage.value.verses
            .filter((v) => v.number >= low && v.number <= high)
            .map((v) => v.number);
        selected.value =
            event.metaKey || event.ctrlKey
                ? [...new Set([...selected.value, ...range])]
                : range;
    } else if (event.metaKey || event.ctrlKey) {
        selected.value = selected.value.includes(number)
            ? selected.value.filter((v) => v !== number)
            : [...selected.value, number];
        anchor.value = number;
    } else {
        selected.value = [number];
        anchor.value = number;
    }
}
function payload() {
    return {
        translation: translation.value,
        book: book.value,
        chapter: chapter.value,
        verses: [...selected.value],
        config: { ...config.value },
        slide_index: slideIndex.value,
    };
}
watch(
    [selected, config],
    () => {
        invalidatePreview();
        if (!selected.value.length || !passage.value) return;
        const generation = previewGeneration;
        const body = payload();
        previewLoading.value = true;
        timer = setTimeout(async () => {
            try {
                const result = await api("/studio/bible/preview", "POST", body);
                if (generation !== previewGeneration) return;
                slides.value = result.slides;
                error.value = "";
                emit("preview", slides.value[0] || null);
            } catch (e) {
                if (generation === previewGeneration) error.value = e.message;
            } finally {
                if (generation === previewGeneration)
                    previewLoading.value = false;
            }
        }, 180);
    },
    { deep: true, flush: "sync" },
);
function selectSlide(index) {
    slideIndex.value = index;
    emit("preview", slides.value[index]);
}
async function publish() {
    if (!ready.value)
        throw new Error(
            "Select verses and wait for Preview before sending to Live.",
        );
    return api("/studio/bible/live", "POST", payload());
}
defineExpose({ publish });
onMounted(loadTranslations);
onUnmounted(() => {
    navigationGeneration++;
    invalidatePreview();
});
</script>
<template>
    <div class="bible-workspace">
        <aside class="library panel bible-library">
            <div class="panel-heading">
                <div>
                    <p class="eyebrow">READ SCRIPTURE</p>
                    <h2>Bible</h2>
                </div>
                <BookOpen :size="20" />
            </div>
            <fieldset :disabled="busy" class="bible-fields">
                <label
                    >Translation<select
                        v-model="translation"
                        aria-label="Bible translation"
                        @change="loadBooks"
                    >
                        <option value="" disabled>Choose a translation</option>
                        <option
                            v-for="v in versions"
                            :key="v.code"
                            :value="v.code"
                        >
                            {{ v.code }} — {{ v.name }}
                        </option>
                    </select></label
                >
                <div v-if="!versions.length" class="field-help">
                    <button
                        class="text-button"
                        :disabled="loading"
                        @click="loadTranslations"
                    >
                        <RefreshCw :size="14" /> Retry Bible connection
                    </button>
                </div>
                <label
                    >Find a book
                    <div class="search-box">
                        <Search :size="16" /><input
                            v-model="query"
                            aria-label="Find Bible book"
                            placeholder="e.g. John"
                        /></div
                ></label>
                <label
                    >Book<select
                        v-model="book"
                        aria-label="Bible book"
                        @change="chooseBook"
                    >
                        <option value="">Choose a book</option>
                        <option
                            v-for="b in filteredBooks"
                            :key="b.id"
                            :value="b.id"
                        >
                            {{ b.name }}
                        </option>
                    </select></label
                >
                <label
                    >Chapter<select
                        v-model="chapter"
                        aria-label="Bible chapter"
                        @change="loadChapter"
                    >
                        <option value="">Choose a chapter</option>
                        <option v-for="c in chapters" :key="c.id" :value="c.id">
                            {{ c.number }}
                        </option>
                    </select></label
                >
            </fieldset>
            <p class="bible-attribution">
                Scripture supplied by
                <a
                    href="https://www.api.bible/"
                    target="_blank"
                    rel="noopener noreferrer"
                    >API.Bible</a
                >. Translation availability depends on your account.
            </p>
        </aside>
        <section class="editor panel bible-editor">
            <div class="panel-heading">
                <div>
                    <p class="eyebrow">PREPARE</p>
                    <h2>{{ passage?.reference || "Select a chapter" }}</h2>
                </div>
                <span v-if="loading || previewLoading" role="status"
                    >Loading…</span
                >
            </div>
            <fieldset :disabled="busy" class="editor-scroll bible-fields">
                <nav class="editor-tabs" aria-label="Bible settings">
                    <button
                        :class="{ active: tab === 'verses' }"
                        @click="tab = 'verses'"
                    >
                        Verses</button
                    ><button
                        :class="{ active: tab === 'design' }"
                        @click="tab = 'design'"
                    >
                        Design
                    </button>
                </nav>
                <p v-if="error" class="bible-error" role="alert">{{ error }}</p>
                <template v-if="tab === 'verses'">
                    <p class="field-help">
                        Click a verse to preview. Shift-click for a range;
                        Ctrl/Cmd-click to add or remove verses. Then send to
                        Live.
                    </p>
                    <p class="field-title">
                        {{ selected.length }}
                        {{ selected.length === 1 ? "verse" : "verses" }}
                        selected
                    </p>
                    <div v-if="slides.length > 1" class="bible-pages">
                        <p class="field-help">
                            This passage spans {{ slides.length }} slides.
                            Select one to preview.
                        </p>
                        <button
                            v-for="(slide, index) in slides"
                            :key="index"
                            :class="{ chosen: slideIndex === index }"
                            :aria-pressed="slideIndex === index"
                            @click="selectSlide(index)"
                        >
                            {{ index + 1 }} · {{ slide.reference }}
                        </button>
                    </div>
                    <div class="bible-verses" aria-label="Chapter verses">
                        <button
                            v-for="verse in passage?.verses || []"
                            :key="verse.number"
                            :aria-label="`Verse ${verse.number}`"
                            :aria-pressed="selected.includes(verse.number)"
                            :class="{ chosen: selected.includes(verse.number) }"
                            @click="selectVerse(verse.number, $event)"
                        >
                            <b>{{ verse.number }}</b><span>{{
                                verse.text
                            }}</span>
                        </button>
                    </div>
                    <p v-if="!passage && !loading" class="field-help">
                        Choose a translation, book and chapter to read the
                        verses.
                    </p>
                    <p v-if="passage?.copyright" class="bible-attribution">
                        {{ passage.copyright }}
                    </p>
                </template>
                <template v-else>
                    <label
                        >Screen format<select
                            v-model="config.layout"
                            aria-label="Bible screen format"
                        >
                            <option value="full">Fullscreen</option>
                            <option value="left">Left half</option>
                            <option value="right">Right half</option>
                            <option value="quarter">Lower quarter</option>
                        </select></label
                    >
                    <div class="colour-fields">
                        <label
                            v-for="[field, title] in [
                                ['background', 'Background'],
                                ['foreground', 'Text'],
                                ['accent', 'Accent'],
                            ]"
                            :key="field"
                            ><span>{{ title }}</span>
                            <div class="colour-input">
                                <input
                                    type="color"
                                    v-model="config[field]"
                                    :aria-label="`${title} colour`"
                                /><input
                                    v-model="config[field]"
                                    maxlength="7"
                                    :aria-label="`${title} hex colour`"
                                /></div
                        ></label>
                    </div>
                    <label
                        >Text size<input
                            type="range"
                            v-model.number="config.font_size"
                            min="30"
                            max="110"
                            aria-label="Bible text size"
                        /><small
                            >Maximum size; longer verses fit
                            automatically.</small
                        ></label
                    >
                    <label
                        >Logo<select
                            v-model="config.logo_id"
                            aria-label="Bible logo"
                        >
                            <option :value="null">No logo</option>
                            <option
                                v-for="logo in logos"
                                :key="logo.id"
                                :value="logo.id"
                            >
                                {{ logo.name }}
                            </option>
                        </select></label
                    >
                    <p class="field-help">
                        These settings apply to the selected passage. Scripture
                        wording cannot be edited.
                    </p>
                </template>
            </fieldset>
        </section>
    </div>
</template>
<style scoped>
.bible-workspace {
    display: contents;
}
.bible-fields {
    border: 0;
    margin: 0;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 18px;
}
.bible-library > .bible-fields {
    padding: 20px;
}
.bible-library label {
    display: block;
    font-size: 11px;
    font-weight: 600;
    color: #4f5b5b;
}
.bible-library select {
    display: block;
    width: 100%;
    margin-top: 7px;
    padding: 10px 11px;
    border: 1px solid #e0e2da;
    border-radius: 5px;
    background: white;
    font-size: 12px;
    font-weight: 400;
    color: #253143;
}
.bible-library .search-box {
    margin: 7px 0 0;
}
.bible-attribution {
    font-size: 11px;
    line-height: 1.55;
    color: #747c6c;
    margin: 16px 20px;
}
.bible-attribution a {
    text-decoration: underline;
}
.bible-editor .bible-attribution {
    margin: 10px 0;
}
.bible-verses,
.bible-pages {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.bible-verses button {
    display: flex;
    gap: 10px;
    text-align: left;
    line-height: 1.55;
    border: 1px solid #dedfd6;
    border-radius: 6px;
    padding: 12px;
    background: white;
    font-size: 13px;
}
.bible-verses b {
    color: #7b885f;
}
.bible-verses .chosen,
.bible-pages .chosen {
    background: #eef1e7;
    border-color: #95a77e;
}
.bible-pages button {
    text-align: left;
    border: 1px solid #dedfd6;
    border-radius: 5px;
    padding: 9px;
    font-size: 11px;
}
.bible-error {
    color: #ad2e24;
    font-size: 13px;
}
.bible-verses button:focus-visible {
    outline: 2px solid #172239;
    outline-offset: 2px;
}
</style>
