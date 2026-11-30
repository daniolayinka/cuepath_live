<script setup>
import { computed, ref, watch, onMounted, onUnmounted, nextTick } from "vue";
import { BookOpen, RefreshCw, Send, CornerDownLeft } from "lucide-vue-next";
import SearchPicker from "./SearchPicker.vue";
import ScreenFormats from "./ScreenFormats.vue";
import { api } from "../lib/api";
import { bibleSlides } from "../lib/bibleSlides";
import { trackBibleView } from "../lib/bibleTracking";
const props = defineProps({
    branding: Object,
    logos: Array,
    busy: Boolean,
    active: { type: Boolean, default: true },
    memory: { type: Object, default: () => ({}) },
    liveSnapshot: Object,
});
const emit = defineEmits(["preview", "ready", "send"]);
const versePanel = ref(null),
    verseInput = ref(props.memory.verseInput || "");
const versions = ref([]),
    books = ref([]),
    translation = ref(""),
    book = ref(""),
    chapter = ref("");
const passage = ref(null),
    selected = ref([]),
    anchor = ref(null);
const error = ref(""),
    loading = ref(false),
    slides = ref([]),
    slideIndex = ref(0),
    tab = ref(props.memory.tab || "verses");
const config = ref({
    layout: "full",
    background: props.branding.background || "#172239",
    foreground: props.branding.foreground || "#FFFFFF",
    accent: props.branding.accent || "#B89A5A",
    logo_id: props.branding.logo_id || null,
    font_size: 86,
    ...(props.memory.config || {}),
});
const chapters = computed(
    () => books.value.find((b) => b.id === book.value)?.chapters || [],
);
const chapterOptions = computed(() =>
    chapters.value.map((chapter) => ({
        id: chapter.id,
        name: String(chapter.number),
    })),
);
const loadedLocation = ref(null),
    retryNavigation = ref(null);
const passageCurrent = computed(
    () =>
        !!passage.value &&
        loadedLocation.value?.translation === translation.value &&
        loadedLocation.value?.book === book.value &&
        loadedLocation.value?.chapter === chapter.value,
);
const canUsePassage = computed(
    () => passageCurrent.value && !loading.value && !retryNavigation.value,
);
const ready = computed(
    () => canUsePassage.value && !!slides.value[slideIndex.value],
);
let navigationGeneration = 0,
    navigationController,
    restoringSlide = null;
async function requestBible(url) {
    navigationController?.abort();
    const controller = new AbortController();
    navigationController = controller;
    let timedOut = false;
    const timeout = setTimeout(() => {
        timedOut = true;
        controller.abort();
    }, 20000);
    try {
        return await api(url, "GET", undefined, { signal: controller.signal });
    } catch (error) {
        if (timedOut)
            throw new Error(
                "Scripture took too long to load. Check your connection and retry.",
            );
        throw error;
    } finally {
        clearTimeout(timeout);
        if (navigationController === controller) navigationController = null;
    }
}
let restoringWorkspace = true;
watch(ready, (value) => emit("ready", value), {
    immediate: true,
    flush: "sync",
});
function invalidatePreview() {
    slides.value = [];
    slideIndex.value = 0;
    emit("preview", null);
}
function resetPassage() {
    invalidatePreview();
    passage.value = null;
    selected.value = [];
    anchor.value = null;
}
async function loadTranslations() {
    const remembered = JSON.parse(JSON.stringify(props.memory));
    const generation = ++navigationGeneration;
    loading.value = true;
    error.value = "";
    retryNavigation.value = null;
    try {
        const result = await requestBible("/studio/bible/translations");
        if (generation !== navigationGeneration) return;
        versions.value = result;
        if (!result.length)
            throw new Error(
                "No requested translations are enabled for this API account.",
            );
        translation.value = result.some(
            (v) => v.code === remembered.translation,
        )
            ? remembered.translation
            : result[0].code;
        await loadBooks(remembered);
    } catch (e) {
        if (generation === navigationGeneration) {
            error.value = e.message;
            retryNavigation.value = () => loadTranslations();
        }
    } finally {
        if (generation === navigationGeneration) loading.value = false;
        restoringWorkspace = false;
        if (versions.value.length && !error.value) rememberBible();
    }
}
async function loadBooks(restore = null) {
    const value = translation.value;
    const generation = ++navigationGeneration;
    books.value = [];
    book.value = "";
    chapter.value = "";
    if (!value) return;
    loading.value = true;
    error.value = "";
    retryNavigation.value = null;
    try {
        const result = await requestBible(
            `/studio/bible/books?translation=${encodeURIComponent(value)}`,
        );
        if (generation !== navigationGeneration) return;
        books.value = result;
        if (restore?.book && result.some((item) => item.id === restore.book)) {
            book.value = restore.book;
            if (
                result
                    .find((item) => item.id === restore.book)
                    .chapters.some((item) => item.id === restore.chapter)
            ) {
                chapter.value = restore.chapter;
                await loadChapter(restore);
            }
        }
    } catch (e) {
        if (generation === navigationGeneration) {
            error.value = e.message;
            retryNavigation.value = () => loadBooks(restore);
        }
    } finally {
        if (generation === navigationGeneration) loading.value = false;
    }
}
function chooseBook(value) {
    verseInput.value = "";
    props.memory.chapterSearch = "";
    book.value = value;
    chapter.value = "";
    navigationGeneration++;
    navigationController?.abort();
    retryNavigation.value = null;
    error.value = "";
    loading.value = false;
}
function chooseChapter(value) {
    verseInput.value = "";
    chapter.value = value;
    if (canUsePassage.value) return;
    loadChapter();
}
async function loadChapter(restore = null) {
    const value = chapter.value;
    const generation = ++navigationGeneration;
    if (!value) {
        loading.value = false;
        return;
    }
    loading.value = true;
    error.value = "";
    retryNavigation.value = null;
    const location = {
        translation: translation.value,
        book: book.value,
        chapter: value,
    };
    try {
        const result = await requestBible(
            `/studio/bible/chapter?${new URLSearchParams({ translation: translation.value, book: book.value, chapter: value })}`,
        );
        if (generation !== navigationGeneration) return;
        if (
            !Array.isArray(result.verses) ||
            !result.verses.length ||
            !result.reference
        ) {
            throw new Error(
                "The selected chapter could not be loaded. Please retry.",
            );
        }
        resetPassage();
        loadedLocation.value = location;
        passage.value = result;
        if (props.active) trackBibleView(result.fums_token);
        if (Array.isArray(restore?.selected)) {
            restoringSlide = restore.slideIndex || 0;
            selected.value = restore.selected.filter((number) =>
                result.verses.some((verse) => verse.number === number),
            );
            anchor.value = restore.anchor ?? selected.value[0] ?? null;
            verseInput.value = restore.verseInput || "";
            await nextTick();
            if (versePanel.value)
                versePanel.value.scrollTop = restore.scrollTop || 0;
        }
    } catch (e) {
        if (generation === navigationGeneration) {
            error.value = e.message;
            retryNavigation.value = () => loadChapter(restore);
        }
    } finally {
        if (generation === navigationGeneration) loading.value = false;
    }
}
function selectVerse(number, event) {
    if (props.busy || !canUsePassage.value) return;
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
    [selected, config, canUsePassage],
    () => {
        if (!canUsePassage.value) return;
        const desiredSlide = restoringSlide ?? slideIndex.value;
        restoringSlide = null;
        if (!selected.value.length) {
            invalidatePreview();
            return;
        }
        slides.value = bibleSlides(
            passage.value,
            selected.value,
            config.value,
            loadedLocation.value.translation,
            props.logos,
        );
        slideIndex.value = Math.min(
            desiredSlide,
            Math.max(0, slides.value.length - 1),
        );
        emit("preview", slides.value[slideIndex.value] || null);
    },
    { deep: true, flush: "sync" },
);
function selectSlide(index) {
    slideIndex.value = index;
    emit("preview", slides.value[index]);
}
async function publish(override) {
    if (!canUsePassage.value || (!override && !ready.value))
        throw new Error(
            "Select verses and wait for Preview before sending to Live.",
        );
    return api("/studio/bible/live", "POST", {
        ...payload(),
        ...(override || {}),
    });
}
async function jumpToVerse() {
    if (props.busy || !canUsePassage.value) return;
    const numbers = [];
    for (const part of verseInput.value.trim().split(/\s*,\s*/)) {
        const match = part.match(/^(\d+)(?:\s*[-–]\s*(\d+))?$/);
        if (!match) {
            error.value = "Enter a verse number or range, such as 16 or 16–18.";
            return;
        }
        const from = Number(match[1]),
            to = Number(match[2] || from);
        if (from > to || to - from > 199) {
            error.value = "Enter a valid verse range.";
            return;
        }
        for (let number = from; number <= to; number++) {
            if (
                !passage.value.verses.some((verse) => verse.number === number)
            ) {
                error.value = `Verse ${number} is not available in this chapter.`;
                return;
            }
            numbers.push(number);
        }
    }
    selected.value = [...new Set(numbers)].sort((a, b) => a - b);
    anchor.value = selected.value[0];
    error.value = "";
    await nextTick();
    versePanel.value
        ?.querySelector(`[data-verse="${selected.value[0]}"]`)
        ?.scrollIntoView({ block: "nearest" });
}
function sendVerse(number) {
    if (props.busy || !canUsePassage.value) return;
    selectVerse(number, {});
    emit("send", { verses: [number], slide_index: 0 });
}
function verseIsLive(verse) {
    const live = props.liveSnapshot;
    return (
        live?.kind === "bible" &&
        live.reference?.startsWith(`${passage.value?.reference}:`) &&
        live.reference?.endsWith(`· ${loadedLocation.value?.translation}`) &&
        live.body?.split("\n").includes(`${verse.number} ${verse.text}`)
    );
}
function rememberBible() {
    if (restoringWorkspace || loading.value || retryNavigation.value) return;
    Object.assign(props.memory, {
        translation: translation.value,
        book: book.value,
        chapter: chapter.value,
        selected: passageCurrent.value ? [...selected.value] : [],
        anchor: passageCurrent.value ? anchor.value : null,
        slideIndex: passageCurrent.value ? slideIndex.value : 0,
        tab: tab.value,
        verseInput: verseInput.value,
        config: { ...config.value },
    });
}
watch(
    [
        translation,
        book,
        chapter,
        selected,
        anchor,
        slideIndex,
        tab,
        verseInput,
        config,
        loading,
    ],
    rememberBible,
    { deep: true },
);
watch(
    () => props.active,
    async (active) => {
        if (!active) return;
        await nextTick();
        if (versePanel.value)
            versePanel.value.scrollTop = props.memory.scrollTop || 0;
        emit("preview", slides.value[slideIndex.value] || null);
        emit("ready", ready.value);
        if (passage.value) trackBibleView(passage.value.fums_token);
    },
);
defineExpose({ publish });
onMounted(loadTranslations);
onUnmounted(() => {
    navigationGeneration++;
    navigationController?.abort();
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
                <SearchPicker
                    id="bible-book"
                    label="Book"
                    aria-label="Bible book"
                    results-label="Bible books"
                    placeholder="Search books…"
                    v-model:search="memory.bookSearch"
                    :options="books"
                    :model-value="book"
                    :disabled="busy || !books.length"
                    @update:model-value="chooseBook"
                />
                <SearchPicker
                    id="bible-chapter"
                    label="Chapter"
                    aria-label="Bible chapter"
                    results-label="Bible chapters"
                    placeholder="Search chapters…"
                    v-model:search="memory.chapterSearch"
                    :options="chapterOptions"
                    :model-value="chapter"
                    :disabled="busy || !chapters.length"
                    @update:model-value="chooseChapter"
                />
                <div class="verse-jump">
                    <label for="verse-jump-input">Verse</label>
                    <div class="verse-jump-controls">
                        <input
                            id="verse-jump-input"
                            v-model="verseInput"
                            aria-label="Jump to verse"
                            placeholder="e.g. 16 or 16–18"
                            :disabled="!canUsePassage"
                            @keydown.enter.prevent="jumpToVerse"
                        /><button
                            class="icon-button"
                            aria-label="Select verses"
                            title="Select verses"
                            :disabled="!canUsePassage"
                            @click="jumpToVerse"
                        >
                            <CornerDownLeft :size="16" /></button
                        ><button
                            class="icon-button send-row"
                            aria-label="Send selected verses to Live"
                            title="Send selection to Live"
                            :disabled="!ready"
                            @click="emit('send')"
                        >
                            <Send :size="16" />
                        </button>
                    </div>
                </div>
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
                <span v-if="loading" role="status" class="bible-loading"
                    ><RefreshCw
                        :size="14"
                        class="bible-spinner"
                    />Loading…</span
                >
            </div>
            <nav
                class="editor-tabs editor-fixed-tabs"
                aria-label="Bible settings"
            >
                <button
                    :disabled="busy"
                    :class="{ active: tab === 'verses' }"
                    @click="tab = 'verses'"
                >
                    Verses</button
                ><button
                    :disabled="busy"
                    :class="{ active: tab === 'design' }"
                    @click="tab = 'design'"
                >
                    Design
                </button>
            </nav>
            <fieldset
                ref="versePanel"
                :disabled="busy"
                class="editor-scroll bible-fields"
                data-memory-scroll="bible-editor"
                @scroll.passive="
                    active && (memory.scrollTop = $event.target.scrollTop)
                "
            >
                <div v-if="error" class="bible-error" role="alert">
                    <p>{{ error }}</p>
                    <button
                        v-if="retryNavigation"
                        type="button"
                        class="text-button"
                        :disabled="loading"
                        @click="retryNavigation()"
                    >
                        <RefreshCw :size="14" />Retry
                    </button>
                </div>
                <p
                    v-if="
                        passage &&
                        (loading || !passageCurrent || retryNavigation)
                    "
                    class="field-help"
                    role="note"
                >
                    Showing {{ passage.reference }} ({{
                        loadedLocation?.translation
                    }}) until the selected chapter is ready.
                </p>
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
                            :disabled="!canUsePassage"
                            @click="selectSlide(index)"
                        >
                            {{ index + 1 }} · {{ slide.reference }}
                        </button>
                    </div>
                    <div class="bible-verses" aria-label="Chapter verses">
                        <div
                            v-for="verse in passage?.verses || []"
                            :key="verse.number"
                            class="bible-verse-row"
                            :class="{ chosen: selected.includes(verse.number) }"
                            :data-verse="verse.number"
                        >
                            <button
                                class="verse-select"
                                :aria-label="`Verse ${verse.number}`"
                                :aria-pressed="selected.includes(verse.number)"
                                :disabled="!canUsePassage"
                                @click="selectVerse(verse.number, $event)"
                            >
                                <b>{{ verse.number }}</b><span>{{
                                    verse.text
                                }}</span
                                ><span
                                    v-if="verseIsLive(verse)"
                                    class="row-live"
                                    role="img"
                                    aria-label="Live"
                                    title="Live"
                                ></span>
                            </button>
                            <button
                                class="icon-button send-row"
                                :disabled="busy || !canUsePassage"
                                :aria-label="`Send verse ${verse.number} to Live`"
                                title="Send verse to Live"
                                @click="sendVerse(verse.number)"
                            >
                                <Send :size="14" />
                            </button>
                        </div>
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
                    <ScreenFormats v-model="config.layout" />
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
.bible-library {
    overflow: visible;
}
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
.bible-attribution {
    font-size: 11px;
    line-height: 1.55;
    color: #747c6c;
    margin: 16px 20px;
}
.bible-library > .bible-attribution {
    margin-top: auto;
    padding-top: 16px;
    flex-shrink: 0;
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
.bible-verses .verse-select {
    display: flex;
    gap: 10px;
    text-align: left;
    line-height: 1.55;
    border: 0;
    flex: 1;
    min-width: 0;
    padding: 12px;
    background: none;
    font-size: 13px;
}
.bible-verses b {
    color: #7b885f;
}
.bible-verse-row.chosen,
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
.bible-verses .verse-select:focus-visible {
    outline: 2px solid #172239;
    outline-offset: 2px;
}
</style>

<style scoped>
.bible-verse-row {
    display: flex;
    align-items: center;
    border: 1px solid #dedfd6;
    border-radius: 6px;
    background: white;
}
.bible-verse-row > .send-row {
    flex: none;
    margin-right: 6px;
}
.verse-jump label {
    display: block;
    font-size: 11px;
    font-weight: 600;
    color: #4f5b5b;
}
.verse-jump-controls {
    display: flex;
    align-items: center;
    gap: 3px;
    margin-top: 7px;
}
.verse-jump-controls input {
    min-width: 0;
    width: 100%;
    padding: 10px;
    border: 1px solid #e0e2da;
    border-radius: 5px;
    background: white;
    font-size: 12px;
}
.verse-jump-controls button {
    flex: none;
    padding: 5px;
}
</style>
