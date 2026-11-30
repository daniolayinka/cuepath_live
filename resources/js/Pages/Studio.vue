<script setup>
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from "vue";
import { Head, router } from "@inertiajs/vue3";
import {
    Type,
    Quote,
    Music2,
    Plus,
    Search,
    ArrowUpRight,
    ArrowRight,
    Copy,
    Trash2,
    Save,
    Settings2,
    Link2,
    Upload,
    Monitor,
    Presentation,
    LogOut,
    X,
    Check,
    ChevronRight,
    Square,
    RefreshCw,
    BookOpen,
    PanelBottom,
    LayoutTemplate,
    CheckCircle2,
} from "lucide-vue-next";
import GraphicStage from "../Components/GraphicStage.vue";
import ScreenFormats from "../Components/ScreenFormats.vue";
import GroupEntries from "../Components/GroupEntries.vue";
import SongSlides from "../Components/SongSlides.vue";
import BibleWorkspace from "../Components/BibleWorkspace.vue";
import {
    blankItem,
    copy,
    snapshotFor,
    songLyrics,
    songSlides,
    splitLyrics,
} from "../lib/graphics";
import {
    useWorkspace,
    identifiedItem,
    identifyEntries,
    moveEntry,
    sameGraphic,
} from "../lib/workspace";
import { api } from "../lib/api";
import { useLiveFeed } from "../lib/feed";
const props = defineProps({
    items: Array,
    logos: Array,
    branding: Object,
    live: Object,
    outputToken: String,
    outputUrl: String,
    settings: Object,
    user: Object,
});
const { state: workspace, flush: flushWorkspace } = useWorkspace(props.user);
const initialKind = ["lower_third", "excerpt", "song", "bible"].includes(
    workspace.activeKind,
)
    ? workspace.activeKind
    : "lower_third";
const studioRoot = ref(null);
const items = ref(
        props.items.map((item) =>
            identifiedItem(
                item,
                workspace.items[`${item.kind}:${item.id}`]?.draft,
            ),
        ),
    ),
    logos = ref(props.logos),
    branding = ref(props.branding),
    kind = ref(initialKind),
    query = ref(""),
    draft = ref(blankItem(initialKind, props.branding)),
    selectedSection = ref(0),
    selectedEntry = ref(0),
    entryFormDirty = ref(false),
    entriesKey = ref(0),
    editorTab = ref("content"),
    baseline = ref(""),
    busy = ref(false),
    error = ref(""),
    notice = ref(""),
    modal = ref(null),
    token = ref(props.outputToken),
    outputUrl = ref(props.outputUrl),
    preferences = ref({}),
    fileInput = ref(null);
const { state: live, connection } = useLiveFeed(
    () => `/output/${token.value}/state`,
    token,
    props.settings,
    props.live,
);
const tabs = [
    {
        key: "lower_third",
        label: "Lower thirds",
        icon: Type,
        description: "Names, titles & introductions",
    },
    {
        key: "excerpt",
        label: "Excerpts",
        icon: Quote,
        description: "Scripture, quotes & key moments",
    },
    {
        key: "song",
        label: "Songs",
        icon: Music2,
        description: "Lyrics, verses & choruses",
    },
    {
        key: "bible",
        label: "Bible",
        icon: BookOpen,
        description: "Scripture · read-only translations",
    },
];
const activeTab = computed(() => tabs.find((t) => t.key === kind.value));
const grouped = computed(
    () => kind.value === "lower_third" || kind.value === "excerpt",
);
const entryField = computed(() =>
    kind.value === "excerpt" ? "excerpts" : "people",
);
const entries = computed(() => draft.value[entryField.value] || []);
const filtered = computed(() =>
    items.value.filter(
        (i) =>
            i.kind === kind.value &&
            `${i.title} ${i.artist || ""} ${Array.isArray(i.people) && i.kind === "lower_third" ? "" : i.config.name || ""} ${Array.isArray(i.excerpts) && i.kind === "excerpt" ? "" : i.config.body || ""} ${(i.sections || []).map((s) => s.text).join(" ")} ${(i.people || []).map((p) => `${p.name} ${p.subtitle || ""}`).join(" ")} ${(i.excerpts || []).map((e) => `${e.body} ${e.reference || ""}`).join(" ")}`
                .toLowerCase()
                .includes(query.value.toLowerCase()),
    ),
);
const bibleMounted = ref(initialKind === "bible");
watch(kind, (value) => {
    if (value === "bible") bibleMounted.value = true;
});
const bibleWorkspace = ref(null),
    biblePreview = ref(null),
    bibleReady = ref(false);
const dirty = computed(
    () =>
        kind.value !== "bible" &&
        JSON.stringify(draft.value) !== baseline.value,
);
const snapshot = computed(() => {
    const s = snapshotFor(
        draft.value,
        selectedSection.value,
        selectedEntry.value,
    );
    s.logo_url =
        logos.value.find((l) => l.id === Number(s.logo_id))?.url || null;
    return s;
});
const preview = computed(() =>
    kind.value === "bible"
        ? biblePreview.value
        : grouped.value && !entries.value.length
          ? null
          : {
                ...snapshot.value,
                ...(snapshot.value.kind === "lower_third"
                    ? {
                          name: snapshot.value.name || "Speaker name",
                          subtitle: snapshot.value.subtitle || "",
                      }
                    : {
                          body:
                              snapshot.value.body ||
                              (kind.value === "song"
                                  ? "Your selected lyrics appear here."
                                  : "Your words belong here."),
                          reference: snapshot.value.reference || "",
                      }),
            },
);
const liveKind = computed(
    () =>
        tabs.find((t) => t.key === live.value?.snapshot?.kind)?.label ||
        "Output clear",
);
function rememberBaseline() {
    baseline.value = JSON.stringify(draft.value);
}
rememberBaseline();
function canLeave() {
    return (
        (!dirty.value && !entryFormDirty.value) ||
        confirm(
            "Discard the changes in Preview? The live screen will stay unchanged.",
        )
    );
}
const memoryKey = computed(() => `${kind.value}:${draft.value.id || "new"}`);
const formMemory = computed(() => (workspace.forms[memoryKey.value] ||= {}));
function captureWorkspace() {
    const section = (workspace.sections[kind.value] ||= { scroll: {} });
    section.itemKey = memoryKey.value;
    section.query = query.value;
    section.pageScroll = window.scrollY;
    workspace.activeKind = kind.value;
    if (kind.value !== "bible")
        workspace.items[memoryKey.value] = {
            draft: copy(draft.value),
            baseline: baseline.value,
            editorTab: editorTab.value,
            selectedEntry: selectedEntry.value,
            selectedEntryId: entries.value[selectedEntry.value]?.id,
            selectedSection: selectedSection.value,
            selectedSlideId: songSlides(draft.value)[selectedSection.value]?.id,
        };
}
function restoreItem(saved) {
    draft.value = identifiedItem(copy(saved.draft), saved.draft);
    baseline.value = saved.baseline || JSON.stringify(draft.value);
    editorTab.value = saved.editorTab === "design" ? "design" : "content";
    const list =
        kind.value === "excerpt" ? draft.value.excerpts : draft.value.people;
    const index = list.findIndex((entry) => entry.id === saved.selectedEntryId);
    selectedEntry.value = Math.max(
        0,
        index < 0 ? Math.min(saved.selectedEntry || 0, list.length - 1) : index,
    );
    const slideIndex = songSlides(draft.value).findIndex(
        (slide) => slide.id === saved.selectedSlideId,
    );
    selectedSection.value =
        slideIndex < 0
            ? Math.min(
                  saved.selectedSection || 0,
                  songSlides(draft.value).length - 1,
              )
            : slideIndex;
    entryFormDirty.value = false;
    entriesKey.value++;
}
async function restoreScroll() {
    const scroll = { ...(workspace.sections[kind.value]?.scroll || {}) };
    const pageScroll = workspace.sections[kind.value]?.pageScroll || 0;
    await nextTick();
    window.scrollTo(0, pageScroll);
    studioRoot.value
        ?.querySelectorAll("[data-memory-scroll]")
        .forEach((element) => {
            element.scrollTop = scroll[element.dataset.memoryScroll] || 0;
        });
}
function rememberPageScroll() {
    const section = (workspace.sections[kind.value] ||= { scroll: {} });
    section.pageScroll = window.scrollY;
}
function rememberScroll(event) {
    const key = event.target?.dataset?.memoryScroll;
    if (!key || (key === "bible-editor" && kind.value !== "bible")) return;
    const section = (workspace.sections[kind.value] ||= { scroll: {} });
    section.scroll ||= {};
    section.scroll[key] = event.target.scrollTop;
}
function restoreSection() {
    const section = workspace.sections[kind.value];
    query.value = section?.query || "";
    const saved = section && workspace.items[section.itemKey];
    if (
        saved &&
        (!saved.draft.id ||
            items.value.some((item) => item.id === saved.draft.id))
    )
        restoreItem(saved);
    else {
        draft.value = blankItem(kind.value, branding.value);
        resetEntries();
        rememberBaseline();
    }
    restoreScroll();
}
function changeKind(next) {
    if (busy.value || next === kind.value) return;
    captureWorkspace();
    kind.value = next;
    restoreSection();
}
function newItem() {
    if (busy.value || (!draft.value.id && !canLeave())) return;
    captureWorkspace();
    delete workspace.forms[`${kind.value}:new`];
    delete workspace.items[`${kind.value}:new`];
    draft.value = blankItem(kind.value, branding.value);
    selectedSection.value = 0;
    resetEntries();
    rememberBaseline();
}
function loadItem(item) {
    if (busy.value) return;
    captureWorkspace();
    const saved = workspace.items[`${kind.value}:${item.id}`];
    if (saved) {
        restoreItem(saved);
        restoreScroll();
        return;
    }
    draft.value = identifiedItem(copy(item));
    draft.value.sections ||= [];
    if (draft.value.kind === "song") {
        draft.value.lyrics = songLyrics(draft.value);
        draft.value.artist ||= "";
    }
    draft.value.people ||=
        draft.value.kind === "lower_third" && draft.value.config.name
            ? [
                  {
                      name: draft.value.config.name,
                      subtitle: draft.value.config.subtitle || "",
                  },
              ]
            : [];
    draft.value.excerpts ||=
        draft.value.kind === "excerpt" && draft.value.config.body
            ? [
                  {
                      body: draft.value.config.body,
                      reference: draft.value.config.reference || "",
                  },
              ]
            : [];
    selectedSection.value = 0;
    resetEntries();
    rememberBaseline();
}
function resetEntries() {
    entriesKey.value++;
    selectedEntry.value = 0;
    selectedSection.value = 0;
    entryFormDirty.value = false;
    editorTab.value = "content";
}
async function run(action, message) {
    if (busy.value) return;
    busy.value = true;
    error.value = "";
    notice.value = "";
    try {
        await action();
        if (message) notice.value = message;
    } catch (e) {
        notice.value = "";
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
function payload() {
    return {
        kind: draft.value.kind,
        title: draft.value.title,
        config: copy(draft.value.config),
        sections: copy(draft.value.sections),
        people: copy(draft.value.people || []),
        excerpts: copy(draft.value.excerpts || []),
        section_index: selectedSection.value,
        person_index: selectedEntry.value,
        excerpt_index: selectedEntry.value,
        ...(kind.value === "song"
            ? {
                  lyrics: songLyrics(draft.value),
                  artist: draft.value.artist || "",
              }
            : {}),
    };
}
async function save() {
    if (entryFormDirty.value) {
        error.value =
            kind.value === "song"
                ? "Use Save lyrics to save the song you are editing first."
                : `Use Add to list or Save ${kind.value === "excerpt" ? "excerpt" : "name"} to save the entry you are editing first.`;
        return;
    }
    await run(async () => {
        const item = await api(
            draft.value.id
                ? `/studio/items/${draft.value.id}`
                : "/studio/items",
            draft.value.id ? "PUT" : "POST",
            payload(),
        );
        items.value = [item, ...items.value.filter((i) => i.id !== item.id)];
        draft.value = identifiedItem(copy(item), draft.value);
        rememberBaseline();
    }, "Saved to your library.");
}
async function saveSongLyrics(lyrics, artist) {
    let saved = false;
    await run(async () => {
        const body = {
            ...payload(),
            lyrics,
            artist,
            sections: identifyEntries(
                splitLyrics(lyrics),
                draft.value.sections,
            ),
        };
        const item = await api(
            draft.value.id
                ? `/studio/items/${draft.value.id}`
                : "/studio/items",
            draft.value.id ? "PUT" : "POST",
            body,
        );
        items.value = [item, ...items.value.filter((i) => i.id !== item.id)];
        draft.value = identifiedItem(copy(item), draft.value);
        selectedSection.value = Math.min(
            selectedSection.value,
            songSlides(item).length - 1,
        );
        entryFormDirty.value = false;
        rememberBaseline();
        saved = true;
    }, "Lyrics saved. Click a slide to preview it.");
    return saved;
}
async function persistEntries(nextEntries, selection) {
    let saved = false;
    await run(
        async () => {
            if (!draft.value.title.trim())
                throw new Error(
                    "Give this group a name before saving an entry.",
                );
            const body = { ...payload(), [entryField.value]: nextEntries };
            const item = await api(
                draft.value.id
                    ? `/studio/items/${draft.value.id}`
                    : "/studio/items",
                draft.value.id ? "PUT" : "POST",
                body,
            );
            items.value = [
                item,
                ...items.value.filter((i) => i.id !== item.id),
            ];
            draft.value = identifiedItem(copy(item), draft.value);
            selectedEntry.value = selection;
            entryFormDirty.value = false;
            rememberBaseline();
            saved = true;
        },
        kind.value === "excerpt"
            ? "Excerpt list saved. Click an excerpt to preview it."
            : "Name list saved. Click a name to preview it.",
    );
    return saved;
}
async function saveEntry(index, entry) {
    const nextEntries = copy(entries.value);
    if (index === null) nextEntries.push(entry);
    else nextEntries[index] = { ...entry, id: nextEntries[index].id };
    if (index === null)
        nextEntries[nextEntries.length - 1] = identifyEntries([
            nextEntries[nextEntries.length - 1],
        ])[0];
    return persistEntries(
        nextEntries,
        index === null ? nextEntries.length - 1 : index,
    );
}
async function removeEntry(index) {
    const nextEntries = copy(entries.value);
    nextEntries.splice(index, 1);
    const selection =
        selectedEntry.value > index
            ? selectedEntry.value - 1
            : Math.min(
                  selectedEntry.value,
                  Math.max(0, nextEntries.length - 1),
              );
    return persistEntries(nextEntries, selection);
}
async function reorderEntries(from, to) {
    const selectedId = entries.value[selectedEntry.value]?.id;
    const next = moveEntry(entries.value, from, to);
    return persistEntries(
        next,
        Math.max(
            0,
            next.findIndex((entry) => entry.id === selectedId),
        ),
    );
}
async function reorderSong(from, to) {
    if (from < 1 || to < 1) return;
    const selectedId = songSlides(draft.value)[selectedSection.value]?.id;
    const sections = moveEntry(draft.value.sections, from - 1, to - 1);
    const saved = await saveSongLyrics(
        sections.map((section) => section.text).join("\n\n"),
        draft.value.artist || "",
    );
    if (saved)
        selectedSection.value = Math.max(
            0,
            songSlides(draft.value).findIndex(
                (slide) => slide.id === selectedId,
            ),
        );
}
function entryIsLive(index) {
    const snapshot = snapshotFor(
        draft.value,
        kind.value === "song" ? index : selectedSection.value,
        kind.value === "song" ? selectedEntry.value : index,
    );
    snapshot.logo_url =
        logos.value.find((logo) => logo.id === Number(snapshot.logo_id))?.url ||
        null;
    return sameGraphic(snapshot, live.value?.snapshot);
}
async function publishEntry(index) {
    if (kind.value === "song") selectedSection.value = index;
    else selectedEntry.value = index;
    await publish();
}
function openProjector() {
    window.open(`/projector/${token.value}`, "_blank", "noopener,noreferrer");
}
async function duplicate() {
    if (!draft.value.id) return;
    await run(async () => {
        const body = payload();
        body.title = `${body.title} (copy)`.slice(0, 160);
        const item = await api("/studio/items", "POST", body);
        items.value.unshift(item);
        draft.value = identifiedItem(copy(item), draft.value);
        rememberBaseline();
    }, "Copy created.");
}
async function remove() {
    if (
        !draft.value.id ||
        !confirm(
            "Delete this saved item? Its published copy will stay on Live until replaced or cleared.",
        )
    )
        return;
    await run(async () => {
        await api(`/studio/items/${draft.value.id}`, "DELETE");
        delete workspace.forms[memoryKey.value];
        delete workspace.items[memoryKey.value];
        items.value = items.value.filter((i) => i.id !== draft.value.id);
        draft.value = blankItem(kind.value, branding.value);
        resetEntries();
        rememberBaseline();
    }, "Item deleted.");
}
async function publish(bibleSelection) {
    await run(async () => {
        const next =
            kind.value === "bible"
                ? await bibleWorkspace.value.publish(
                      bibleSelection?.verses ? bibleSelection : undefined,
                  )
                : await api("/studio/live", "POST", payload());
        if (next.revision >= (live.value?.revision || 0)) live.value = next;
    }, "Sent to Live.");
}
async function clear() {
    await run(async () => {
        const next = await api("/studio/live", "DELETE");
        if (next.revision >= (live.value?.revision || 0)) live.value = next;
    }, "Live screen cleared.");
}
async function upload(event) {
    const file = event.target.files?.[0];
    if (!file) return;
    await run(async () => {
        const body = new FormData();
        body.append("logo", file);
        const logo = await api("/studio/logos", "POST", body);
        logos.value.unshift(logo);
        draft.value.config.logo_id = logo.id;
        if (modal.value === "branding") preferences.value.logo_id = logo.id;
    }, "Logo uploaded.");
    event.target.value = "";
}
function openPreferences() {
    preferences.value = {
        ...copy(branding.value),
        fade_ms: live.value?.fade_ms ?? 300,
        reduced_motion: live.value?.reduced_motion ?? false,
    };
    modal.value = "branding";
}
async function savePreferences() {
    await run(async () => {
        const result = await api("/studio/branding", "PUT", preferences.value);
        branding.value = result.branding;
        live.value = {
            snapshot: result.snapshot,
            revision: result.revision,
            fade_ms: result.fade_ms,
            reduced_motion: result.reduced_motion,
        };
        modal.value = null;
    }, "Branding saved. New items will use these defaults.");
}
async function copyLink() {
    notice.value = "";
    try {
        if (navigator.clipboard) {
            await navigator.clipboard.writeText(outputUrl.value);
        } else {
            const input = document.querySelector(
                'input[aria-label="OBS output URL"]',
            );
            input.focus();
            input.select();
            if (!document.execCommand("copy")) throw new Error();
        }
        notice.value = "OBS link copied.";
    } catch {
        error.value = "Select the link and copy it manually.";
    }
}
async function regenerate() {
    if (
        !confirm(
            "Replace the OBS link? The previous link will stop displaying graphics. You will need to update your OBS Browser Source.",
        )
    )
        return;
    await run(async () => {
        const result = await api("/studio/output/regenerate", "POST");
        token.value = result.token;
        outputUrl.value = result.url;
    }, "New OBS link created. Update the Browser Source in OBS.");
}
function beforeLeave(e) {
    captureWorkspace();
    const stored = flushWorkspace();
    if (!stored && (dirty.value || entryFormDirty.value)) {
        e.preventDefault();
        e.returnValue = "";
    }
}
let noticeTimer, errorTimer;
watch(
    notice,
    (value) => {
        clearTimeout(noticeTimer);
        if (value)
            noticeTimer = setTimeout(() => {
                notice.value = "";
            }, 4000);
    },
    { flush: "sync" },
);
watch(
    error,
    (value) => {
        clearTimeout(errorTimer);
        if (value)
            errorTimer = setTimeout(() => {
                error.value = "";
            }, 8000);
    },
    { flush: "sync" },
);
onUnmounted(() => {
    clearTimeout(noticeTimer);
    clearTimeout(errorTimer);
});
restoreSection();
watch(
    [draft, query, editorTab, selectedEntry, selectedSection, baseline],
    captureWorkspace,
    { deep: true },
);
onMounted(() => {
    window.addEventListener("beforeunload", beforeLeave);
    window.addEventListener("scroll", rememberPageScroll, { passive: true });
    restoreScroll();
});
onUnmounted(() => {
    window.removeEventListener("beforeunload", beforeLeave);
    window.removeEventListener("scroll", rememberPageScroll);
});
</script>
<template>
    <main ref="studioRoot" class="studio-app" @scroll.capture="rememberScroll">
        <Head title="Control room" />
        <header class="topbar">
            <a href="/" class="wordbrand" aria-label="NewTribes Assembly home">
                <img
                    class="studio-logo"
                    :src="'/newtribes-logo.png'"
                    alt="NewTribes Assembly"
                />
            </a>
            <nav class="top-navigation" aria-label="Main navigation">
                <button
                    v-for="tab in tabs"
                    :key="tab.key"
                    :class="{ active: kind === tab.key }"
                    :aria-current="kind === tab.key ? 'page' : undefined"
                    @click="changeKind(tab.key)"
                >
                    <component :is="tab.icon" :size="16" />{{ tab.label }}
                </button>
            </nav>
            <div class="top-actions">
                <button
                    class="secondary obs-link-button"
                    aria-label="OBS output link"
                    @click="modal = 'output'"
                >
                    <Link2 :size="17" />
                    <span class="obs-link-label">OBS output link</span>
                    <ArrowUpRight :size="16" />
                </button>
                <button
                    class="secondary projector-link-button"
                    title="Open projector"
                    aria-label="Open projector"
                    @click="openProjector"
                >
                    <Presentation :size="19" /><span
                        class="projector-link-label"
                        >Projector</span
                    >
                </button>
                <button
                    class="icon-button"
                    title="Branding and transitions"
                    aria-label="Branding and transitions"
                    @click="openPreferences"
                >
                    <Settings2 :size="20" /></button
                ><span class="user-avatar" :title="user?.name">{{
                    user?.name?.charAt(0).toUpperCase()
                }}</span
                ><button
                    class="icon-button"
                    title="Sign out"
                    aria-label="Sign out"
                    @click="router.post('/logout')"
                >
                    <LogOut :size="18" />
                </button>
            </div>
        </header>
        <nav class="section-rail" aria-label="Content sections">
            <button
                v-for="tab in tabs"
                :key="tab.key"
                :class="{ active: kind === tab.key }"
                :aria-label="tab.label"
                :aria-current="kind === tab.key ? 'page' : undefined"
                :title="tab.label"
                @click="changeKind(tab.key)"
            >
                <component :is="tab.icon" :size="17" /><span
                    class="rail-label"
                    >{{ tab.label }}</span
                >
            </button>
        </nav>
        <div class="notification-region">
            <div v-if="error" class="banner error" role="alert">
                <span>{{ error }}</span><button
                    aria-label="Dismiss error"
                    @click="error = ''"
                >
                    ×
                </button>
            </div>
            <div v-if="notice" class="banner success" role="status">
                <CheckCircle2 :size="17" /><span>{{ notice }}</span
                ><button aria-label="Dismiss notification" @click="notice = ''">
                    ×
                </button>
            </div>
        </div>
        <section class="workspace">
            <BibleWorkspace
                v-if="bibleMounted"
                v-show="kind === 'bible'"
                ref="bibleWorkspace"
                :branding="branding"
                :memory="workspace.bible"
                :live-snapshot="live?.snapshot"
                :active="kind === 'bible'"
                @send="publish"
                :logos="logos"
                :busy="busy"
                @preview="biblePreview = $event"
                @ready="bibleReady = $event"
            />
            <aside v-if="kind !== 'bible'" class="library panel">
                <div class="panel-heading">
                    <div>
                        <p class="eyebrow">YOUR LIBRARY</p>
                        <h2>{{ activeTab.label }}</h2>
                    </div>
                    <span class="count">{{ filtered.length }}</span>
                </div>
                <button class="new-item" @click="newItem">
                    <Plus :size="18" />Create
                    {{ grouped ? "group" : "song" }}
                </button>
                <div class="search-box">
                    <Search :size="16" /><input
                        v-model="query"
                        :placeholder="
                            kind === 'song'
                                ? 'Search songs or lyrics…'
                                : 'Search saved items…'
                        "
                        aria-label="Search saved items"
                    />
                </div>
                <div class="library-items" data-memory-scroll="library">
                    <button
                        v-for="item in filtered"
                        :key="item.id"
                        class="library-item"
                        :class="{ selected: draft.id === item.id }"
                        @click="loadItem(item)"
                    >
                        <span class="item-symbol"
                            ><component :is="activeTab.icon" :size="18" /></span
                        ><span class="item-description"
                            ><strong>{{ item.title }}</strong
                            ><small>{{
                                kind === "song"
                                    ? `${songSlides(item).length} slides`
                                    : kind === "lower_third"
                                      ? `${item.people?.length || 0} ${item.people?.length === 1 ? "name" : "names"}`
                                      : kind === "excerpt"
                                        ? `${item.excerpts?.length || 0} ${item.excerpts?.length === 1 ? "excerpt" : "excerpts"}`
                                        : item.config.name ||
                                          item.config.reference ||
                                          item.config.layout
                            }}</small></span
                        ><ChevronRight :size="14" />
                    </button>
                    <div v-if="!filtered.length" class="library-empty">
                        <component :is="activeTab.icon" :size="28" />
                        <h3>
                            {{ query ? "Nothing found" : "A fresh canvas" }}
                        </h3>
                        <p>
                            {{
                                query
                                    ? "Try another search."
                                    : `Create your first ${grouped ? "group" : "song"} and save it here for next time.`
                            }}
                        </p>
                    </div>
                </div>
                <div class="library-note">
                    <span class="tiny-dot"></span> Saved items are ready to
                    reuse.
                </div>
            </aside>
            <section v-if="kind !== 'bible'" class="editor panel">
                <div class="panel-heading">
                    <div>
                        <p class="eyebrow">PREPARE</p>
                        <h2>
                            {{
                                grouped
                                    ? draft.id
                                        ? draft.title
                                        : "Create a group"
                                    : draft.id
                                      ? draft.title
                                      : "Create a song"
                            }}
                        </h2>
                    </div>
                    <span class="unsaved" v-if="dirty || entryFormDirty"
                        >Unsaved</span
                    >
                </div>
                <div class="editor-fixed-controls">
                    <label
                        >{{ grouped ? "Group name" : "Song title"
                        }}<input
                            v-model="draft.title"
                            maxlength="160"
                            :placeholder="
                                kind === 'lower_third'
                                    ? 'e.g. Sundays'
                                    : kind === 'excerpt'
                                      ? 'e.g. Opening scripture'
                                      : 'e.g. Song title'
                            "
                    /></label>
                    <nav
                        class="editor-tabs"
                        :aria-label="
                            grouped ? 'Group settings' : 'Song settings'
                        "
                    >
                        <button
                            :class="{ active: editorTab === 'content' }"
                            :aria-pressed="editorTab === 'content'"
                            @click="editorTab = 'content'"
                        >
                            {{
                                kind === "excerpt"
                                    ? "Excerpts"
                                    : kind === "song"
                                      ? "Slides"
                                      : "Names"
                            }}
                        </button>
                        <button
                            :class="{ active: editorTab === 'design' }"
                            :aria-pressed="editorTab === 'design'"
                            @click="editorTab = 'design'"
                        >
                            Design
                        </button>
                    </nav>
                </div>
                <div class="editor-scroll" data-memory-scroll="editor">
                    <GroupEntries
                        v-if="grouped"
                        v-show="editorTab === 'content'"
                        :key="`${draft.id || 'new'}:${entriesKey}`"
                        :entries="entries"
                        :type="kind"
                        :selected="selectedEntry"
                        :busy="busy"
                        :save-entry="saveEntry"
                        :remove-entry="removeEntry"
                        :memory="formMemory"
                        :is-live="entryIsLive"
                        @send="publishEntry"
                        @reorder="reorderEntries"
                        @select="selectedEntry = $event"
                        @dirty="entryFormDirty = $event"
                    />
                    <template
                        v-if="kind === 'lower_third' && editorTab === 'design'"
                        ><label class="field-title">Template</label>
                        <div class="template-options">
                            <button
                                :class="{
                                    chosen: draft.config.template === 'logo',
                                }"
                                @click="draft.config.template = 'logo'"
                            >
                                <div class="mini-tag" aria-hidden="true">
                                    <span class="mini-logo">◈</span><i></i>
                                </div>
                                <span>With logo</span
                                ><Check
                                    v-if="draft.config.template === 'logo'"
                                    :size="14"
                                /></button
                            ><button
                                :class="{
                                    chosen: draft.config.template === 'plain',
                                }"
                                @click="draft.config.template = 'plain'"
                            >
                                <div class="mini-tag" aria-hidden="true">
                                    <i></i>
                                </div>
                                <span>Without logo</span
                                ><Check
                                    v-if="draft.config.template === 'plain'"
                                    :size="14"
                                />
                            </button>
                        </div>
                        <p class="field-help">
                            This design applies to every name in this group.
                        </p>
                    </template>
                    <SongSlides
                        v-if="kind === 'song'"
                        v-show="editorTab === 'content'"
                        :key="`${draft.id || 'new'}:${entriesKey}`"
                        :item="draft"
                        :selected="selectedSection"
                        :busy="busy"
                        :save-lyrics="saveSongLyrics"
                        :memory="formMemory"
                        :is-live="entryIsLive"
                        @send="publishEntry"
                        @reorder="reorderSong"
                        @select="selectedSection = $event"
                        @dirty="entryFormDirty = $event"
                    />
                    <ScreenFormats
                        v-if="
                            (kind === 'song' || kind === 'excerpt') &&
                            editorTab === 'design'
                        "
                        v-model="draft.config.layout"
                    />
                    <template v-if="editorTab === 'design'">
                        <div class="editor-divider"></div>
                        <div class="field-row">
                            <label class="field-title">Make it yours</label
                            ><button
                                class="text-button"
                                @click="
                                    Object.assign(draft.config, {
                                        background: branding.background,
                                        foreground: branding.foreground,
                                        accent: branding.accent,
                                        logo_id: branding.logo_id,
                                    })
                                "
                            >
                                Use defaults
                            </button>
                        </div>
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
                                        v-model="draft.config[field]"
                                        :aria-label="`${title} colour`"
                                    /><input
                                        v-model="draft.config[field]"
                                        maxlength="7"
                                        :aria-label="`${title} hex colour`"
                                    /></div
                            ></label>
                        </div>
                        <label
                            >Text size
                            <span class="range-value">{{
                                draft.config.font_size
                            }}</span><input
                                type="range"
                                v-model.number="draft.config.font_size"
                                min="30"
                                max="110"
                            /><small
                                >Maximum size; longer text automatically
                                fits.</small
                            ></label
                        >
                        <template
                            v-if="
                                kind !== 'lower_third' ||
                                draft.config.template === 'logo'
                            "
                            ><label
                                >Logo<select v-model="draft.config.logo_id">
                                    <option :value="null">No logo</option>
                                    <option
                                        v-for="logo in logos"
                                        :key="logo.id"
                                        :value="logo.id"
                                    >
                                        {{ logo.name }}
                                    </option>
                                </select></label
                            ><button
                                class="upload-button"
                                @click="fileInput.click()"
                            >
                                <Upload :size="15" /> Upload a logo
                                <small>PNG, JPG, WebP · up to 4 MB</small>
                            </button></template
                        >
                    </template>
                </div>
                <footer class="editor-footer">
                    <button class="secondary" :disabled="busy" @click="save">
                        <Save :size="16" />{{
                            grouped ? "Save group" : "Save song"
                        }}
                    </button>
                    <div>
                        <button
                            class="icon-button"
                            :disabled="!draft.id || busy || entryFormDirty"
                            title="Duplicate saved item"
                            aria-label="Duplicate saved item"
                            @click="duplicate"
                        >
                            <Copy :size="17" /></button
                        ><button
                            class="icon-button danger"
                            :disabled="!draft.id || busy"
                            title="Delete saved item"
                            aria-label="Delete saved item"
                            @click="remove"
                        >
                            <Trash2 :size="17" />
                        </button>
                    </div>
                </footer>
            </section>
            <section class="monitor-column">
                <div class="monitor panel">
                    <div class="monitor-heading">
                        <h2 title="Only you can see this">
                            <span class="preview-dot"></span>Preview
                        </h2>
                        <div class="monitor-header-actions">
                            <span class="monitor-hint"
                                >Ready for the screen?</span
                            >
                            <button
                                class="primary"
                                :disabled="
                                    busy ||
                                    (grouped && !entries.length) ||
                                    (kind === 'bible' && !bibleReady)
                                "
                                @click="publish()"
                            >
                                Send to Live <ArrowRight :size="14" />
                            </button>
                        </div>
                    </div>
                    <GraphicStage
                        :snapshot="preview"
                        :revision="'preview'"
                        checker
                        fit
                    />
                    <div class="preview-caption">
                        <span>{{ activeTab.description }}</span><span
                            >1920 × 1080</span
                        >
                    </div>
                </div>
                <div class="monitor live-monitor panel">
                    <div class="monitor-heading">
                        <h2>
                            <span
                                class="live-dot"
                                :class="{ on: live?.snapshot }"
                            ></span
                            >Live
                        </h2>
                        <div class="monitor-header-actions">
                            <span class="monitor-kind">{{ liveKind }}</span>
                            <span
                                class="live-label"
                                :class="{ on: live?.snapshot }"
                                >{{ live?.snapshot ? "ON AIR" : "CLEAR" }}</span
                            >
                            <button
                                class="clear-button"
                                :disabled="busy || !live?.snapshot"
                                @click="clear"
                            >
                                <Square :size="13" />Clear Live
                            </button>
                        </div>
                    </div>
                    <GraphicStage
                        :snapshot="live?.snapshot"
                        :revision="live?.revision"
                        :fade="live?.fade_ms ?? 300"
                        :reduced="live?.reduced_motion"
                        checker
                        fit
                    />
                </div>
                <footer class="studio-status">
                    <span
                        ><span
                            class="status-dot"
                            :class="{ warning: connection === 'Reconnecting' }"
                        ></span
                        >{{ connection }}</span
                    ><span>{{
                        live?.reduced_motion
                            ? "No motion"
                            : `Fade · ${live?.fade_ms ?? 300} ms`
                    }}</span
                    ><span>One item at a time</span>
                </footer>
            </section>
        </section>
        <footer class="workspace-heading workspace-footer">
            <div>
                <p class="eyebrow">YOUR CONTROL ROOM</p>
                <h1>Prepare the next moment<span>.</span></h1>
                <p class="muted">
                    Everything starts in Preview. You decide when it goes live.
                </p>
            </div>
        </footer>

        <input
            type="file"
            ref="fileInput"
            class="hidden"
            accept="image/png,image/jpeg,image/webp"
            @change="upload"
        />
        <div v-if="modal" class="modal-backdrop" @click.self="modal = null">
            <section
                class="modal"
                role="dialog"
                aria-modal="true"
                :aria-label="
                    modal === 'output' ? 'OBS output link' : 'Studio branding'
                "
            >
                <div class="modal-heading">
                    <div>
                        <p class="eyebrow">
                            {{
                                modal === "output"
                                    ? "CONNECT YOUR BROADCAST"
                                    : "YOUR STUDIO, YOUR STYLE"
                            }}
                        </p>
                        <h2>
                            {{
                                modal === "output"
                                    ? "One link. Every moment."
                                    : "Branding & transitions"
                            }}
                        </h2>
                    </div>
                    <button
                        class="icon-button"
                        aria-label="Close dialog"
                        @click="modal = null"
                    >
                        <X :size="21" />
                    </button>
                </div>
                <template v-if="modal === 'output'"
                    ><p class="muted">
                        Add this link to an OBS Browser Source. It always
                        displays the current Live item.
                    </p>
                    <label
                        >OBS output URL<input
                            :value="outputUrl"
                            readonly
                            aria-label="OBS output URL"
                            @focus="$event.target.select()"
                    /></label>
                    <div class="modal-actions">
                        <button class="primary" @click="copyLink">
                            <Copy :size="16" />Copy link</button
                        ><a
                            class="secondary"
                            :href="outputUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            >Open output <ArrowUpRight :size="16"
                        /></a>
                    </div>
                    <div class="obs-guide">
                        <Monitor :size="25" />
                        <div>
                            <strong>In OBS Studio</strong>
                            <p>
                                Sources → + → Browser → paste the URL.<br />Set
                                Width to <b>1920</b> and Height to
                                <b>1080</b>.<br />Keep the default transparent
                                background.
                            </p>
                        </div>
                    </div>
                    <div class="regenerate">
                        <p>
                            Need a new link? Regenerating disconnects the old
                            output. You will need to replace the URL in OBS.
                        </p>
                        <button
                            class="text-button danger"
                            :disabled="busy"
                            @click="regenerate"
                        >
                            <RefreshCw :size="14" />Regenerate output link
                        </button>
                    </div></template
                >
                <form v-else @submit.prevent="savePreferences">
                    <label
                        >Organisation name<input
                            v-model="preferences.name"
                            maxlength="100"
                            required
                    /></label>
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
                                    v-model="preferences[field]"
                                    :aria-label="`Default ${title} colour`"
                                /><input
                                    v-model="preferences[field]"
                                    maxlength="7"
                                /></div
                        ></label>
                    </div>
                    <label
                        >Default logo<select v-model="preferences.logo_id">
                            <option :value="null">No logo</option>
                            <option
                                v-for="logo in logos"
                                :key="logo.id"
                                :value="logo.id"
                            >
                                {{ logo.name }}
                            </option>
                        </select></label
                    ><button
                        type="button"
                        class="upload-button"
                        @click="fileInput.click()"
                    >
                        <Upload :size="16" />Upload a logo
                    </button>
                    <div class="editor-divider"></div>
                    <label
                        >Fade duration
                        <span class="range-value"
                            >{{ preferences.fade_ms }} ms</span
                        ><input
                            type="range"
                            min="100"
                            max="1500"
                            step="50"
                            v-model.number="preferences.fade_ms" /></label
                    ><label class="checkbox-label"
                        ><input
                            type="checkbox"
                            v-model="preferences.reduced_motion"
                        />Reduce motion (instant content changes)</label
                    >
                    <p class="muted field-help">
                        Brand colours apply to new items. Saved items and live
                        graphics keep their existing colours.
                    </p>
                    <button class="primary" :disabled="busy">
                        Save preferences <Check :size="16" />
                    </button>
                </form>
                <p v-if="error" class="error" role="alert">{{ error }}</p>
            </section>
        </div>
    </main>
</template>
