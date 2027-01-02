<script setup>
import OpenInCompanion from "./OpenInCompanion.vue";
import ProductionControls from "./ProductionControls.vue";
import BibleAttribution from "./BibleAttribution.vue";
import CuePathGlyph from "./CuePathGlyph.vue";
import { computed, ref, watch, onMounted, onUnmounted, nextTick } from "vue";
import { Bookmark, RefreshCw, Send } from "lucide-vue-next";
import SearchPicker from "./SearchPicker.vue";
import DisplayControls from "./DisplayControls.vue";
import { referenceSuggestions } from "../lib/bibleReference";
import { api } from "../lib/api";
import { bibleSlides, verseLabel } from "../lib/bibleSlides";
import { trackBibleView } from "../lib/bibleTracking";
const props = defineProps({
    landing: Object,
    preparedEditions: Array,
    branding: Object,
    logos: Array,
    busy: Boolean,
    active: { type: Boolean, default: true },
    memory: { type: Object, default: () => ({}) },
    liveSnapshot: Object,
});
const emit = defineEmits(["select-logo", "preview", "ready", "send", "worship-background"]);
props.memory.bookmarks ||= [];
delete props.memory.recent;
if (props.memory.libraryView === "recent") props.memory.libraryView = "browse";
const libraryView = computed({
    get: () =>
        props.memory.libraryView === "bookmarked" ? "bookmarked" : "browse",
    set: (value) => (props.memory.libraryView = value),
});
const referenceKey = (entry) =>
    JSON.stringify([
        entry.translation,
        entry.second_translation || null,
        entry.book,
        entry.chapter,
        entry.selected,
    ]);
const currentReference = computed(() =>
    canUsePassage.value && selected.value.length
        ? {
              translation: translation.value,
              second_translation: second.value,
              book: book.value,
              chapter: chapter.value,
              selected: [...selected.value].sort((a, b) => a - b),
              anchor: anchor.value,
              slideIndex: 0,
              label: `${passage.value.reference}:${[...selected.value].sort((a, b) => a - b).join(", ")} · ${editionLabel(translation.value)}${second.value ? " / " + editionLabel(second.value) : ""}`,
          }
        : null,
);
const bookmarked = computed(
    () =>
        currentReference.value &&
        props.memory.bookmarks.some(
            (entry) =>
                referenceKey(entry) === referenceKey(currentReference.value),
        ),
);
function toggleReference(entry = currentReference.value) {
    if (!entry) return;
    const key = referenceKey(entry);
    props.memory.bookmarks = props.memory.bookmarks.some(
        (saved) => referenceKey(saved) === key,
    )
        ? props.memory.bookmarks.filter((saved) => referenceKey(saved) !== key)
        : [JSON.parse(JSON.stringify(entry)), ...props.memory.bookmarks];
}
async function openReference(entry) {
    if (props.busy || loading.value) return;
    if (!versions.value.some((version) => version.code === entry.translation)) {
        error.value =
            "This translation is not available. Open Browse to choose an available translation.";
        return;
    }
    second.value = versions.value.some(
        (v) => v.code === entry.second_translation,
    )
        ? entry.second_translation
        : "";
    translation.value = entry.translation;
    await loadBooks(entry);
}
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
const second = ref("");
const rightPassage = ref(null);
const rightError = ref("");
const rightRetry = ref(0);
const edition = (code) => versions.value.find((v) => v.code === code);
const editionLabel = (code) => edition(code)?.label || code;
const languageOf = (code) => edition(code)?.language || "English";
const optionsFor = (language) =>
    versions.value.filter((v) => (v.language || "English") === language);
function editionPicker(code, other) {
    const available = versions.value.filter((v) => v.code !== other);
    const language = languageOf(code);
    const languageChoices = new Set(
        available.map((v) => v.language || "English"),
    );
    return {
        code,
        language,
        languages: [...languageChoices].map((name) => ({ id: name, name })),
        translations: available
            .filter((v) => (v.language || "English") === language)
            .map((v) => ({
                id: v.code,
                name:
                    [v.label || v.code, v.name].join(" — ") +
                    (v.coverage ? " · " + v.coverage : ""),
            })),
    };
}
const pickers = computed(() => ({
    left: editionPicker(translation.value, second.value),
    right: editionPicker(second.value, translation.value),
}));
function changeLanguage(language, right = false) {
    const other = right ? translation.value : second.value;
    const candidate = optionsFor(language).find((v) => v.code !== other);
    if (!candidate) return;
    selectEdition(candidate.code, right);
}
function selectEdition(code, right) {
    if (right) second.value = code;
    else {
        translation.value = code;
        changeTranslation();
    }
}
function addLanguage() {
    const choice =
        versions.value.find(
            (v) => languageOf(v.code) !== languageOf(translation.value),
        ) || versions.value.find((v) => v.code !== translation.value);
    if (choice) second.value = choice.code;
}
function swapLanguages() {
    [translation.value, second.value] = [second.value, translation.value];
    changeTranslation();
}
function useOneLanguage() {
    if (error.value && rightPassage.value) {
        translation.value = second.value;
        second.value = "";
        changeTranslation();
    } else second.value = "";
}
watch(
    [second, book, chapter, rightRetry],
    async ([code, bookId, chapterId], _, cleanup) => {
        rightPassage.value = null;
        rightError.value = "";
        if (!code || !bookId || !chapterId) return;
        let current = true;
        const controller = new AbortController();
        cleanup(() => {
            current = false;
            controller.abort();
        });
        const timeout = setTimeout(() => controller.abort(), 20000);
        try {
            const data = await api(
                `/studio/bible/chapter?${new URLSearchParams({ translation: code, book: bookId, chapter: chapterId })}`,
                "GET",
                undefined,
                { signal: controller.signal },
            );
            if (
                !Array.isArray(data?.verses) ||
                !data.verses.length ||
                !data.reference
            ) {
                throw new Error("The selected chapter could not be loaded.");
            }
            if (current) rightPassage.value = data;
        } catch (e) {
            if (current) rightError.value = e.message;
        } finally {
            clearTimeout(timeout);
        }
    },
    { flush: "sync" },
);
function rightMatches(number) {
    const left = passage.value?.verses.find((v) => v.number === number);
    const right = rightPassage.value?.verses.find((v) => v.number === number);
    return !!left && !!right && left.end === right.end;
}
const absentVerse = computed(
    () => rightPassage.value && selected.value.find((n) => !rightMatches(n)),
);
const columnsReady = computed(
    () => !second.value || (!!rightPassage.value && !absentVerse.value),
);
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
const referenceSearch = ref("");
function editableReference() {
    if (!passage.value) return "";
    const ranges = [];
    for (const number of [...selected.value].sort((a, b) => a - b)) {
        const last = ranges.at(-1);
        if (last && last[1] + 1 === number) last[1] = number;
        else ranges.push([number, number]);
    }
    const verses = ranges
        .map(([from, to]) => (from === to ? String(from) : `${from}–${to}`))
        .join(",");
    return passage.value.reference + (verses ? `:${verses}` : "");
}
const referenceOptions = computed(() =>
    referenceSuggestions(referenceSearch.value, books.value),
);
const referenceId = computed(() => {
    const location = loadedLocation.value;
    if (!location) return "";
    return `${location.chapter}:`;
});
const referencePickerOptions = computed(() => {
    if (referenceSearch.value) return referenceOptions.value;
    return passage.value
        ? [{ id: referenceId.value, name: passage.value.reference }]
        : [];
});
async function chooseReference(id) {
    const entry = referenceOptions.value.find((option) => option.id === id);
    if (!entry) return;
    book.value = entry.book;
    chapter.value = entry.chapter;
    libraryView.value = "browse";
    await loadChapter({ ...entry, strictSelection: true });
}
async function changeTranslation() {
    const restore = loadedLocation.value
        ? {
              ...loadedLocation.value,
              selected: [...selected.value],
              anchor: anchor.value,
              slideIndex: slideIndex.value,
              strictSelection: !!second.value,
              scrollTop: versePanel.value?.scrollTop || 0,
          }
        : null;
    await loadBooks(restore);
}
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
    () =>
        canUsePassage.value &&
        columnsReady.value &&
        !!slides.value[slideIndex.value],
);
watch(
    [selected, canUsePassage],
    () => {
        if (canUsePassage.value) referenceSearch.value = editableReference();
    },
    { deep: true },
);
let navigationGeneration = 0,
    navigationController,
    restoringSlide = null;
const responseCache = new Map();
async function requestBible(url) {
    navigationController?.abort();
    if (responseCache.has(url)) return responseCache.get(url);
    const controller = new AbortController();
    navigationController = controller;
    let timedOut = false;
    const timeout = setTimeout(() => {
        timedOut = true;
        controller.abort();
    }, 20000);
    try {
        const result = await api(url, "GET", undefined, {
            signal: controller.signal,
        });
        if (!url.includes("YV-")) responseCache.set(url, result);
        return result;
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
let landingPassage = props.landing;
let savedEditions = JSON.stringify(props.preparedEditions || []);
let savingEditions = false;
const editionSyncError = ref("");
async function syncEditions() {
    if (savingEditions || !props.active || !translation.value) return;
    savingEditions = true;
    try {
        while (props.active) {
            const left = translation.value;
            const right = second.value || null;
            const key = JSON.stringify(right ? [left, right] : [left]);
            if (!edition(left) || (right && !edition(right)) || left === right || key === savedEditions) break;
            await api("/studio/bible/editions", "PUT", { translation: left, second_translation: right });
            savedEditions = key;
        }
        editionSyncError.value = "";
    } catch {
        editionSyncError.value = "Bible editions could not sync to Remote.";
    } finally {
        savingEditions = false;
    }
}
watch([translation, second, () => props.active], syncEditions);

async function loadTranslations() {
    const remembered = JSON.parse(JSON.stringify(props.memory));
    if (props.preparedEditions?.length) {
        remembered.translation = props.preparedEditions[0];
        remembered.second_translation = props.preparedEditions[1] || "";
    }
    if (landingPassage?.translation && landingPassage.book && landingPassage.chapter) {
        const verse = Number(landingPassage.verse);
        Object.assign(remembered, { translation: landingPassage.translation, book: landingPassage.book,
            chapter: landingPassage.chapter, selected: [verse], anchor: verse, slideIndex: 0, verseInput: "" });
    }
    if (landingPassage?.second_translation) remembered.second_translation = landingPassage.second_translation;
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
                "The supported Bible translations are temporarily unavailable. Please retry.",
            );
        if (remembered.second_translation) {
            const missing = [remembered.translation, remembered.second_translation].find(code => !edition(code));
            if (missing) {
                translation.value = remembered.translation;
                second.value = remembered.second_translation;
                throw new Error(`The prepared Bible edition ${missing} is unavailable. Retry or choose an available edition.`);
            }
        }
        translation.value = result.some(
            (v) => v.code === remembered.translation,
        )
            ? remembered.translation
            : result[0].code;
        second.value = result.some(
            (v) => v.code === remembered.second_translation,
        )
            ? remembered.second_translation
            : "";
        await loadBooks(remembered);
        landingPassage = null;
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
        if (!restore?.book) {
            book.value = "";
            chapter.value = "";
        }
        if (
            restore?.book &&
            !result.some(
                (item) =>
                    item.id === restore.book &&
                    item.chapters.some((c) => c.id === restore.chapter),
            )
        ) {
            throw new Error(
                "This edition does not contain the selected chapter. Choose another passage or edition.",
            );
        }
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
        const requested = restore?.selected || [];
        if (
            restore?.strictSelection &&
            requested.some(
                (number) =>
                    !result.verses.some((verse) => verse.number === number),
            )
        ) {
            throw new Error(
                `${result.reference} has verses ${result.verses[0].number}–${result.verses.at(-1).number}. Enter a verse within that range.`,
            );
        }
        selected.value = [];
        anchor.value = null;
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
            if (versePanel.value) {
                if (restore.strictSelection && selected.value.length) {
                    versePanel.value
                        .querySelector(`[data-verse="${selected.value[0]}"]`)
                        ?.scrollIntoView({ block: "nearest" });
                } else {
                    versePanel.value.scrollTop = restore.scrollTop || 0;
                }
            }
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
const effectiveConfig = computed(() => props.branding.worship_background
    ? { ...config.value, background: props.branding.worship_background }
    : config.value);
function payload() {
    return {
        translation: translation.value,
        book: book.value,
        chapter: chapter.value,
        verses: [...selected.value],
        second_translation: second.value || null,
        config: { ...effectiveConfig.value, logo_id: props.branding.logo_id },
        slide_index: slideIndex.value,
    };
}
watch(
    [
        selected,
        config,
        canUsePassage,
        columnsReady,
        rightPassage,
        second,
        () => props.branding.worship_background,
        () => props.branding.logo_id,
        () => props.logos,
    ],
    () => {
        if (!canUsePassage.value && !second.value) return;
        if (!canUsePassage.value || !columnsReady.value) {
            invalidatePreview();
            return;
        }
        const desiredSlide = restoringSlide ?? slideIndex.value;
        restoringSlide = null;
        if (!selected.value.length) {
            invalidatePreview();
            return;
        }
        slides.value = bibleSlides(
            passage.value,
            selected.value,
            { ...effectiveConfig.value, logo_id: props.branding.logo_id },
            editionLabel(loadedLocation.value.translation),
            props.logos,
            second.value
                ? {
                      passage: rightPassage.value,
                      label: editionLabel(second.value),
                  }
                : null,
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
async function publish(override, composition) {
    if (
        !columnsReady.value ||
        !canUsePassage.value ||
        (!override && !ready.value)
    )
        throw new Error(
            "Select verses and wait for Preview before sending to Live.",
        );
    return api("/studio/bible/live", "POST", {
        ...payload(),
        composition,
        ...(override || {}),
    });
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
        live.reference?.endsWith(
            `· ${editionLabel(loadedLocation.value?.translation)}`,
        ) &&
        (second.value
            ? live.columns?.[1]?.reference.endsWith(
                  `· ${editionLabel(second.value)}`,
              )
            : !live.columns) &&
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
        second_translation: second.value,
        tab: tab.value,
        verseInput: verseInput.value,
        config: { ...config.value },
    });
}
watch(
    [
        translation,
        second,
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
function setTransparent(value) {
    config.value = { ...config.value, transparent: value };
}
function setLayout(value) {
    config.value = { ...config.value, layout: value };
}
defineExpose({ publish, setTransparent, setLayout });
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
            <OpenInCompanion :resource-status="loading ? 'Bible loading' : retryNavigation ? 'Bible load failed' : ''" library="bible" :context="{ translation, second_translation: second || undefined, book, chapter, verse: currentReference?.selected[0] }" />
            <div class="panel-heading">
                <div>
                    <p class="eyebrow">READ SCRIPTURE</p>
                    <h2>Bible</h2>
                </div>
                <CuePathGlyph name="bible" variant="solid" :size="20" />
            </div>
            <nav class="song-library-filters" aria-label="Bible library filter">
                <button
                    :aria-pressed="libraryView === 'browse'"
                    @click="libraryView = 'browse'"
                >
                    Browse
                </button>
                <button
                    :aria-pressed="libraryView === 'bookmarked'"
                    @click="libraryView = 'bookmarked'"
                >
                    <Bookmark :size="13" />Bookmarked
                </button>
            </nav>
            <button
                class="text-button bible-bookmark-current"
                :disabled="!currentReference || busy"
                :aria-pressed="!!bookmarked"
                @click="toggleReference()"
            >
                <Bookmark
                    :size="14"
                    :fill="bookmarked ? 'currentColor' : 'none'"
                />{{
                    bookmarked ? "Bookmarked selection" : "Bookmark selection"
                }}
            </button>
            <div
                v-if="libraryView === 'bookmarked'"
                class="library-items bible-reference-list"
            >
                <div
                    v-for="entry in memory.bookmarks"
                    :key="referenceKey(entry)"
                    class="library-row"
                >
                    <button
                        class="library-item"
                        :disabled="busy || loading"
                        @click="openReference(entry)"
                    >
                        <span class="item-description"
                            ><strong>{{ entry.label }}</strong></span
                        >
                    </button>
                    <button
                        v-if="libraryView === 'bookmarked'"
                        class="icon-button"
                        :aria-label="`Remove bookmark ${entry.label}`"
                        @click="toggleReference(entry)"
                    >
                        <Bookmark :size="15" fill="currentColor" />
                    </button>
                </div>
                <p v-if="!memory.bookmarks.length" class="field-help">
                    Bookmark a verse selection in Browse to find it here.
                </p>
            </div>
            <fieldset
                v-show="libraryView === 'browse'"
                :disabled="busy"
                class="bible-fields"
            >
                <SearchPicker
                    id="bible-reference"
                    editable
                    :label="second ? 'Passage for both columns' : 'Passage'"
                    aria-label="Bible passage"
                    results-label="Bible passage suggestions"
                    placeholder="e.g. Gen 2:5 or John 3 16–18"
                    v-model:search="referenceSearch"
                    :options="referencePickerOptions"
                    :filter-options="false"
                    :model-value="referenceId"
                    :disabled="busy || !books.length"
                    @update:model-value="chooseReference"
                />
                <fieldset
                    v-for="side in second ? ['left', 'right'] : ['left']"
                    :key="side"
                    class="edition-column"
                >
                    <legend>
                        {{
                            second
                                ? side === "left"
                                    ? "Left column"
                                    : "Right column"
                                : "Bible edition"
                        }}
                    </legend>
                    <SearchPicker
                        :id="`bible-${side}-language`"
                        label="Language"
                        :aria-label="side + ' language'"
                        :results-label="side + ' language choices'"
                        placeholder="Search languages"
                        :options="pickers[side].languages"
                        :model-value="pickers[side].language"
                        :disabled="busy || !versions.length"
                        @update:model-value="
                            changeLanguage($event, side === 'right')
                        "
                    />
                    <SearchPicker
                        :id="`bible-${side}-translation`"
                        label="Translation"
                        :aria-label="
                            side === 'left'
                                ? 'Bible translation'
                                : 'Right translation'
                        "
                        :results-label="side + ' translation choices'"
                        placeholder="Search translations"
                        :options="pickers[side].translations"
                        :model-value="pickers[side].code"
                        :disabled="busy || !versions.length"
                        @update:model-value="
                            selectEdition($event, side === 'right')
                        "
                    />
                </fieldset>
                <div class="edition-actions">
                    <template v-if="second">
                        <button
                            type="button"
                            class="secondary"
                            @click="swapLanguages"
                        >
                            Swap columns
                        </button>
                        <button
                            type="button"
                            class="text-button"
                            @click="useOneLanguage"
                        >
                            Use one language
                        </button>
                    </template>
                    <button
                        v-else-if="versions.length > 1"
                        type="button"
                        class="secondary"
                        @click="addLanguage"
                    >
                        Add second language
                    </button>
                </div>
                <div v-if="!versions.length" class="field-help">
                    <button
                        class="text-button"
                        :disabled="loading"
                        @click="loadTranslations"
                    >
                        <RefreshCw :size="14" /> Retry Bible connection
                    </button>
                </div>
            </fieldset>
            <p class="bible-attribution">
                Scripture supplied by
                <a
                    href="https://bible.helloao.org/"
                    target="_blank"
                    rel="noopener noreferrer"
                    >AO Lab Free Use Bible API</a
                >. Public-domain editions.
            </p>
        </aside>
        <section class="editor panel bible-editor">
            <ProductionControls />
            <p v-if="editionSyncError" role="alert">{{ editionSyncError }} <button @click="syncEditions">Retry</button></p>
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
            <DisplayControls
                @select-logo="emit('select-logo', $event)"
                :layout-controls="false"
                shared-background
                :model-value="effectiveConfig"
                @update:model-value="config = $event"
                @worship-background="emit('worship-background', $event)"
                :branding="branding"
                :logos="logos"
                :disabled="busy"
            />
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
                    <p>
                        {{
                            second
                                ? "Left column · " +
                                  editionLabel(translation) +
                                  ": "
                                : ""
                        }}{{ error }}
                    </p>
                    <button
                        v-if="retryNavigation"
                        type="button"
                        class="text-button"
                        :disabled="loading"
                        @click="retryNavigation()"
                    >
                        <RefreshCw :size="14" />Retry
                    </button>
                    <button
                        v-if="second && rightPassage"
                        class="text-button"
                        @click="useOneLanguage"
                    >
                        Use one language
                    </button>
                </div>
                <div
                    v-if="second && (rightError || absentVerse)"
                    class="bible-error"
                    role="alert"
                >
                    <strong
                        >{{ languageOf(second) }} ({{ editionLabel(second) }}) ·
                        Right column</strong
                    >
                    <p v-if="absentVerse">
                        The translations do not match at verse
                        {{ absentVerse }}. Choose another verse or continue with
                        the left column.
                    </p>
                    <p v-else-if="rightError.includes('does not contain')">
                        This translation does not include the selected book.
                        Choose another passage or continue with the left column.
                    </p>
                    <p v-else>
                        Couldn’t load
                        {{ passageCurrent ? passage.reference : chapter }} in
                        {{ languageOf(second) }}. Retry to preview both columns.
                    </p>
                    <div class="recovery-actions">
                        <button
                            v-if="
                                !absentVerse &&
                                !rightError.includes('does not contain')
                            "
                            type="button"
                            class="secondary"
                            @click="rightRetry++"
                        >
                            Retry {{ editionLabel(second) }}
                        </button>
                        <button
                            type="button"
                            class="secondary"
                            @click="useOneLanguage"
                        >
                            Use {{ editionLabel(translation) }} only
                        </button>
                    </div>
                </div>
                <p v-else-if="second && chapter && !rightPassage" role="status">
                    Loading right column…
                </p>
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
                <template v-if="true">
                    <details
                        v-if="!error && !rightError && !absentVerse"
                        class="selection-help"
                    >
                        <summary>How to select verses</summary>
                        <p>
                            Click a verse to preview it. Shift-click the last
                            verse to select a range. Ctrl-click (⌘-click on Mac)
                            to add or remove individual verses. Choose Send Live
                            when ready.
                        </p>
                    </details>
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
                                :aria-label="`Verse ${verseLabel(verse)}`"
                                :aria-pressed="selected.includes(verse.number)"
                                :disabled="!canUsePassage"
                                @click="selectVerse(verse.number, $event)"
                            >
                                <b>{{ verseLabel(verse) }}</b><span>{{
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
                                :disabled="
                                    busy ||
                                    !canUsePassage ||
                                    (!!second && !rightMatches(verse.number))
                                "
                                :aria-label="`Send verse ${verse.number} to Live`"
                                title="Send verse to Live"
                                @click="sendVerse(verse.number)"
                            >
                                <Send :size="14" />
                            </button>
                        </div>
                    </div>
                    <p v-if="!passage && !loading" class="field-help">
                        Enter a passage above to read the verses.
                    </p>
                    <template
                        v-for="col in [
                            { id: translation, data: passage },
                            { id: second, data: rightPassage },
                        ]"
                        :key="col.id"
                    >
                        <details
                            v-if="
                                col.id &&
                                col.data?.verses.some((v) => v.notes?.length)
                            "
                        >
                            <summary>
                                {{ editionLabel(col.id) }} footnotes
                            </summary>
                            <template
                                v-for="v in col.data.verses"
                                :key="v.number"
                            >
                                <p
                                    v-for="(note, index) in v.notes"
                                    :key="index"
                                >
                                    {{ v.number }} · {{ note }}
                                </p>
                            </template>
                        </details>
                        <p v-if="col.id && col.data?.copyright" class="bible-attribution">
                            <BibleAttribution :credit="col.data" />
                        </p>
                    </template>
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
    border-inline-start: 3px solid #ba8326;
    padding: 10px 12px;
    background: color-mix(in srgb, #ba8326 9%, transparent);
    color: inherit;
    font-size: 13px;
}
.bible-error p {
    margin: 4px 0 8px;
}
.recovery-actions,
.bible-error:has(> button) {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}
.bible-error:has(> button) p {
    width: 100%;
}
.selection-help {
    font-size: 12px;
}
.selection-help summary {
    cursor: pointer;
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

<style scoped>
.edition-column {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 118px), 1fr));
    gap: 8px;
    min-width: 0;
    margin: 0;
    padding: 8px 10px 12px;
    border: 1px solid color-mix(in srgb, currentColor 22%, transparent);
    border-radius: 6px;
}
.edition-column legend {
    font-weight: 600;
    margin-bottom: 6px;
}
.edition-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
</style>
