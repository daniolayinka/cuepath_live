<script setup>
import BrandLogo from "../Components/BrandLogo.vue";
import { readBrowserValue } from "../lib/browser-storage";
import "../../css/studio-theme.css";
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from "vue";
import { Head, router } from "@inertiajs/vue3";
import {
    Moon,
    CreditCard,
    Sun,
    Bookmark,
    Pencil,
    ChevronDown,
    MoveHorizontal,
    Type,
    Users,
    Mic,
    Video,
    FileText,
    Quote,
    Music2,
    Plus,
    Search,
    ArrowUpRight,
    ArrowRight,
    Copy,
    Trash2,
    Save,
    SlidersHorizontal,
    Contrast,
    Cast,
    Link2,
    Upload,
    Monitor,
    LogOut,
    X,
    Check,
    ChevronRight,
    Square,
    RefreshCw,
    BookOpen,
    PanelBottom,
    LayoutTemplate,
} from "lucide-vue-next";
import TickerWorkspace from "../Components/TickerWorkspace.vue";
import TeamMembers from "../Components/TeamMembers.vue";
import GraphicStage from "../Components/GraphicStage.vue";
import DisplayControls from "../Components/DisplayControls.vue";
import PaidFeaturePreview from "../Components/PaidFeaturePreview.vue";
import GroupEntries from "../Components/GroupEntries.vue";
import SongSlides from "../Components/SongSlides.vue";
import ContentLibraryEditor from "../Components/ContentLibraryEditor.vue";
import SongLibraryEditor from "../Components/SongLibraryEditor.vue";
import MediaWorkspace from "../Components/MediaWorkspace.vue";
import TranscribeWorkspace from "../Components/TranscribeWorkspace.vue";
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
import { stillSlideshow } from "../lib/media";
const props = defineProps({
    items: Array,
    songBookmarks: { type: Array, default: () => [] },
    logos: Array,
    branding: Object,
    live: Object,
    outputToken: String,
    outputUrl: String,
    settings: Object,
    user: Object,
    plan: Object,
});
const { state: workspace, flush: flushWorkspace } = useWorkspace(props.user);
const requestedKind = new URLSearchParams(location.search).get("section");
const initialChoice =
    requestedKind === "song" ||
    props.plan?.features?.[workspace.activeKind] === false
        ? "song"
        : workspace.activeKind;
const initialKind = [
    "lower_third",
    "excerpt",
    "song",
    "bible",
    "transcribe",
    "video",
    "file",
    "ticker",
].includes(initialChoice)
    ? initialChoice
    : "lower_third";
const featureLocked = computed(
    () => props.plan?.features?.[kind.value] === false,
);
const teamOpen = ref(false);
const profileMenu = ref(null);
const railProfileMenu = ref(null);
const userInitials = computed(() => {
    const names = (props.user?.name || "Account").trim().split(/\s+/);
    return (
        names[0][0] + (names.length > 1 ? names.at(-1)[0] : "")
    ).toUpperCase();
});
function profileToggled(event, location) {
    if (!event.target.open) return;
    const other =
        location === "header" ? railProfileMenu.value : profileMenu.value;
    if (other) other.open = false;
}
function closeProfileMenu(location) {
    const menu =
        location === "header" ? profileMenu.value : railProfileMenu.value;
    if (!menu) return;
    menu.open = false;
    menu.querySelector("summary")?.focus();
}
const darkMode = ref(readBrowserValue("cuepath-theme", "-theme") === "dark");
watch(darkMode, (value) =>
    localStorage.setItem("cuepath-theme", value ? "dark" : "light"),
);
const appearanceStatus = ref("");
const appearanceQueues = new Map();
function updateAppearance(config) {
    draft.value.config = config;
    if (!draft.value.id) return;
    const id = draft.value.id;
    const body = copy(payload());
    appearanceStatus.value = "Saving appearance…";
    const previous = appearanceQueues.get(id) || Promise.resolve();
    const pending = previous
        .catch(() => {})
        .then(async () => {
            try {
                const item = await api(
                    `/studio/items/${id}/appearance`,
                    "PATCH",
                    body,
                );
                libraryGeneration++;
                items.value = items.value.map((current) =>
                    current.id === id
                        ? {
                              ...current,
                              config: item.config,
                              updated_at: item.updated_at,
                          }
                        : current,
                );
                if (draft.value.id === id) {
                    const saved = JSON.parse(baseline.value);
                    saved.config = copy(item.config);
                    baseline.value = JSON.stringify(saved);
                    if (
                        JSON.stringify(draft.value.config) ===
                        JSON.stringify(body.config)
                    )
                        appearanceStatus.value = "Appearance saved";
                }
            } catch (failure) {
                if (draft.value.id === id) {
                    appearanceStatus.value = "Appearance not saved";
                    error.value =
                        failure.message ||
                        "Could not save appearance. Try changing the setting again.";
                }
            }
        });
    appearanceQueues.set(id, pending);
    pending.finally(() => {
        if (appearanceQueues.get(id) === pending) appearanceQueues.delete(id);
    });
}
const songEditor = ref(null);
const songLibraryEditor = ref(null);
const songEditorSession = ref({ saving: false });
let libraryGeneration = 0;
workspace.songEditor ||= {};
const songLibraryView = ref(workspace.songEditor.view || "all");
watch(songLibraryView, (value) => {
    workspace.songEditor.view = value;
});
function openSongEditor(item = null) {
    if (songLibraryEditor.value?.open(item)) songLibraryView.value = "editor";
}
function songContentSaved(item) {
    libraryGeneration++;
    items.value = [
        identifiedItem(item),
        ...items.value.filter((saved) => saved.id !== item.id),
    ];
}
function libraryItemRemoved(id) {
    libraryGeneration++;
    items.value = items.value.filter((item) => item.id !== id);
}
const songEditing = ref(false);
const contentEditing = ref(false);
const navigationGroups = [
    { label: "Worship", keys: ["song", "bible"] },
    { label: "Graphics", keys: ["lower_third", "excerpt", "ticker"] },
    { label: "Media", keys: ["video", "file"] },
];
function editContent() {
    contentEditing.value = true;
    songEditor.value?.open();
}
function editLibraryItem(item) {
    if (item.kind === "song") openSongEditor(item);
    else openGroupEditor(item);
}
function cancelContent() {
    if (kind.value === "song") {
        songEditor.value?.cancel();
        if (songEditor.value?.editing) return;
    }
    const original = items.value.find((item) => item.id === draft.value.id);
    if (original) draft.value.title = original.title;
    contentEditing.value = false;
    nextTick(() => {
        const target =
            kind.value === "song"
                ? studioRoot.value?.querySelector(
                      `.library-edit[data-item-id="${draft.value.id}"]`,
                  )
                : studioRoot.value?.querySelector(".edit-content");
        target?.focus();
    });
}
function closeProfile(event) {
    studioRoot.value?.querySelectorAll(".navigation-group").forEach((menu) => {
        if (!menu.contains(event.target)) menu.open = false;
    });
    for (const menu of [profileMenu.value, railProfileMenu.value]) {
        if (menu && !menu.contains(event.target)) menu.open = false;
    }
}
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
    noticeArea = ref("editor"),
    modal = ref(null),
    token = ref(props.outputToken),
    outputUrl = ref(props.outputUrl),
    preferences = ref({}),
    fileInput = ref(null);
const {
    state: live,
    connection,
    clockOffset,
} = useLiveFeed(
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
tabs.push({
    key: "transcribe",
    label: "Transcribe",
    icon: Mic,
    description: "Capture and review spoken words",
});
const transcribeMounted = ref(initialKind === "transcribe");
const transcribeBusy = ref(false);
const transcribeStatus = ref("idle");
const transcribeSessionOn = computed(() =>
    ["starting", "listening", "reconnecting", "paused", "stopping"].includes(
        transcribeStatus.value,
    ),
);
const transcribeIndicator = computed(() =>
    transcribeStatus.value === "paused"
        ? "Transcription paused"
        : "Transcription recording",
);
const transcribeWorkspace = ref(null),
    transcribePreview = ref(null),
    transcribeReady = ref(false);
watch(kind, (value) => {
    if (value === "transcribe") transcribeMounted.value = true;
});
tabs.push(
    {
        key: "ticker",
        label: "Ticker",
        icon: MoveHorizontal,
        description: "Scrolling announcements · independent live layer",
    },
    {
        key: "video",
        label: "Video",
        icon: Video,
        description: "Videos and images · account-controlled playback",
    },
    {
        key: "file",
        label: "Files",
        icon: FileText,
        description: "PDF pages and published presentations",
    },
);
const tickerMounted = ref(initialKind === "ticker"),
    tickerWorkspace = ref(null),
    tickerPreview = ref(null),
    tickerReady = ref(false);
const previewTicker = computed(() =>
    kind.value === "ticker"
        ? tickerPreview.value
        : live.value?.ticker
          ? { ...live.value.ticker, playing: false, preview_static: true }
          : null,
);
const videoMounted = ref(initialKind === "video"),
    filesMounted = ref(initialKind === "file");
const videoWorkspace = ref(null),
    filesWorkspace = ref(null);
const mediaPreviews = ref({ video: null, file: null }),
    mediaReady = ref({ video: false, file: false });
const mediaActive = computed(() => ["video", "file"].includes(kind.value));
workspace.media ||= { video: {}, file: {} };
workspace.ticker ||= {};
watch(kind, (value) => {
    if (value === "ticker") tickerMounted.value = true;
    if (value === "video") videoMounted.value = true;
    if (value === "file") filesMounted.value = true;
});
const stillBackground = ref(null);
watch(
    [kind, () => live.value?.background?.playback_id],
    () => {
        stillBackground.value = stillSlideshow(
            live.value?.background,
            Date.now() + clockOffset.value,
        );
    },
    { immediate: true },
);
const previewBackground = computed(() =>
    mediaActive.value
        ? mediaPreviews.value[kind.value]
        : live.value?.background?.kind === "slideshow"
          ? stillBackground.value
          : live.value?.background,
);
function mediaChanged(next) {
    if (next.revision >= (live.value?.revision || 0)) live.value = next;
}
async function stopTicker() {
    await run(async () =>
        mediaChanged(await api("/studio/ticker/live", "DELETE")),
    );
}
async function stopBackground() {
    await run(
        async () => mediaChanged(await api("/studio/media/live", "DELETE")),
        "",
    );
}
const activeTab = computed(() => tabs.find((t) => t.key === kind.value));
const grouped = computed(
    () => kind.value === "lower_third" || kind.value === "excerpt",
);
workspace.groupEditors ||= {};
workspace.groupEditors.excerpt ||= {};
workspace.groupEditors.lower_third ||= {};
const groupLibraryEditor = ref(null);
const groupEditorSessions = ref({
    excerpt: { saving: false },
    lower_third: { saving: false },
});
const groupEditorMemory = computed(() => workspace.groupEditors[kind.value]);
const libraryView = computed({
    get: () =>
        kind.value === "song"
            ? songLibraryView.value
            : groupEditorMemory.value.view || "all",
    set: (value) => {
        if (kind.value === "song") songLibraryView.value = value;
        else groupEditorMemory.value.view = value;
    },
});
function openGroupEditor(item = null) {
    if (groupLibraryEditor.value?.open(item)) libraryView.value = "editor";
}
const entryField = computed(() =>
    kind.value === "excerpt" ? "excerpts" : "people",
);
const entries = computed(() => draft.value[entryField.value] || []);
const songBookmarks = ref(new Set(props.songBookmarks));
const onlyBookmarks = ref(songLibraryView.value === "bookmarked");
const bookmarking = ref(new Set());
async function toggleBookmark(item) {
    if (bookmarking.value.has(item.id)) return;
    bookmarking.value.add(item.id);
    const next = !songBookmarks.value.has(item.id);
    try {
        await api(`/studio/items/${item.id}/bookmark`, "PUT", {
            bookmarked: next,
        });
        if (next) songBookmarks.value.add(item.id);
        else songBookmarks.value.delete(item.id);
    } catch (e) {
        error.value = e.message;
    } finally {
        bookmarking.value.delete(item.id);
    }
}
const filtered = computed(() =>
    items.value.filter(
        (i) =>
            i.kind === kind.value &&
            (libraryView.value !== "bookmarked" ||
                songBookmarks.value.has(i.id)) &&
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
watch(
    () => draft.value.id,
    () => {
        appearanceStatus.value = "";
    },
);
const dirty = computed(
    () =>
        !["bible", "transcribe", "video", "file", "ticker"].includes(
            kind.value,
        ) &&
        (() => {
            if (!draft.value.id || !baseline.value)
                return JSON.stringify(draft.value) !== baseline.value;
            const current = { ...draft.value },
                saved = JSON.parse(baseline.value);
            delete current.config;
            delete saved.config;
            return JSON.stringify(current) !== JSON.stringify(saved);
        })(),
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
    kind.value === "ticker"
        ? live.value?.snapshot
        : mediaActive.value
          ? previewBackground.value?.keep_graphics && live.value?.snapshot
              ? { ...live.value.snapshot, transparent: true }
              : null
          : kind.value === "transcribe"
            ? transcribePreview.value
            : kind.value === "bible"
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
        (live.value?.background
            ? ["pdf", "slides"].includes(live.value.background.kind)
                ? "Files"
                : "Video"
            : live.value?.ticker
              ? "Ticker"
              : "Output clear"),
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
    if (
        !["bible", "transcribe", "video", "file", "ticker"].includes(kind.value)
    )
        workspace.items[memoryKey.value] = {
            draft: copy(draft.value),
            baseline: baseline.value,
            editorTab: editorTab.value,
            contentEditing: contentEditing.value,
            selectedEntry: selectedEntry.value,
            selectedEntryId: entries.value[selectedEntry.value]?.id,
            selectedSection: selectedSection.value,
            selectedSlideId: songSlides(draft.value)[selectedSection.value]?.id,
        };
}
function restoreItem(saved) {
    draft.value = identifiedItem(copy(saved.draft), saved.draft);
    baseline.value = saved.baseline || JSON.stringify(draft.value);
    editorTab.value = "content";
    contentEditing.value = !!saved.contentEditing;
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
    if (["transcribe", "video", "file", "ticker"].includes(kind.value)) {
        restoreScroll();
        return;
    }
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
    studioRoot.value?.querySelectorAll(".navigation-group").forEach((menu) => {
        menu.open = false;
    });
    if (busy.value || next === kind.value) return;
    captureWorkspace();
    contentEditing.value = false;
    songEditing.value = false;
    kind.value = next;
    restoreSection();
}
function newItem() {
    if (kind.value === "song") {
        openSongEditor();
        return;
    }
    if (grouped.value) {
        openGroupEditor();
        return;
    }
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
    contentEditing.value = false;
    songEditing.value = false;
    const saved = workspace.items[`${kind.value}:${item.id}`];
    if (
        saved &&
        (JSON.stringify(saved.draft) !== saved.baseline ||
            (saved.draft.updated_at === item.updated_at &&
                (item.kind !== "song"
                    ? saved.draft.title === item.title &&
                      JSON.stringify(saved.draft.people) ===
                          JSON.stringify(item.people) &&
                      JSON.stringify(saved.draft.excerpts) ===
                          JSON.stringify(item.excerpts)
                    : saved.draft.title === item.title &&
                      (saved.draft.artist || "") === (item.artist || "") &&
                      songLyrics(saved.draft) === songLyrics(item))))
    ) {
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
async function run(
    action,
    message = "",
    area = modal.value ? "modal" : "editor",
) {
    if (busy.value) return;
    busy.value = true;
    error.value = "";
    notice.value = "";
    noticeArea.value = area;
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
    if (kind.value === "song" && songEditor.value?.editing) {
        if (await songEditor.value.save()) {
            songEditor.value?.finishEditing();
            contentEditing.value = false;
        }
        return;
    }
    if (entryFormDirty.value) {
        error.value =
            kind.value === "song"
                ? "Save the song you are editing first."
                : `Use Add to list or Save ${kind.value === "excerpt" ? "excerpt" : "name"} to save the entry you are editing first.`;
        return;
    }
    await run(async () => {
        const body = payload();
        if (kind.value === "song" && draft.value.id) {
            const current = items.value.find(
                (item) => item.id === draft.value.id,
            );
            if (current)
                Object.assign(body, {
                    title: current.title,
                    artist: current.artist || "",
                    lyrics: songLyrics(current),
                    sections: copy(current.sections),
                });
        }
        const item = await api(
            draft.value.id
                ? `/studio/items/${draft.value.id}`
                : "/studio/items",
            draft.value.id ? "PUT" : "POST",
            body,
        );
        items.value = [item, ...items.value.filter((i) => i.id !== item.id)];
        draft.value = identifiedItem(copy(item), draft.value);
        rememberBaseline();
        contentEditing.value = false;
    }, "Saved.");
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
    }, "Saved.");
    return saved;
}
async function persistEntries(nextEntries, selection) {
    let saved = false;
    await run(async () => {
        if (!draft.value.title.trim())
            throw new Error("Give this group a name before saving an entry.");
        const body = { ...payload(), [entryField.value]: nextEntries };
        const item = await api(
            draft.value.id
                ? `/studio/items/${draft.value.id}`
                : "/studio/items",
            draft.value.id ? "PUT" : "POST",
            body,
        );
        items.value = [item, ...items.value.filter((i) => i.id !== item.id)];
        draft.value = identifiedItem(copy(item), draft.value);
        selectedEntry.value = selection;
        entryFormDirty.value = false;
        rememberBaseline();
        saved = true;
    }, "Saved.");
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
            kind.value === "ticker"
                ? await tickerWorkspace.value.publish()
                : mediaActive.value
                  ? await (
                        kind.value === "video"
                            ? videoWorkspace.value
                            : filesWorkspace.value
                    ).publish()
                  : kind.value === "transcribe"
                    ? await transcribeWorkspace.value.publish(
                          bibleSelection?.id ? bibleSelection : undefined,
                      )
                    : kind.value === "bible"
                      ? await bibleWorkspace.value.publish(
                            bibleSelection?.verses ? bibleSelection : undefined,
                        )
                      : await api("/studio/live", "POST", payload());
        if (next.revision >= (live.value?.revision || 0)) live.value = next;
    });
}
async function clear() {
    await run(async () => {
        const next = await api("/studio/live", "DELETE");
        if (next.revision >= (live.value?.revision || 0)) live.value = next;
    });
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
    await run(
        async () => {
            const result = await api(
                "/studio/branding",
                "PUT",
                preferences.value,
            );
            branding.value = result.branding;
            live.value = {
                snapshot: result.snapshot,
                revision: result.revision,
                fade_ms: result.fade_ms,
                reduced_motion: result.reduced_motion,
            };
            modal.value = null;
        },
        "Saved.",
        "settings",
    );
}
async function copyLink() {
    notice.value = "";
    noticeArea.value = "modal";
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
    if (
        !stored &&
        (dirty.value || entryFormDirty.value || workspace.songEditor.dirty)
    ) {
        e.preventDefault();
        e.returnValue = "";
    }
}
let noticeTimer;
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
onUnmounted(() => {
    clearTimeout(noticeTimer);
});
restoreSection();
watch(
    [draft, query, editorTab, selectedEntry, selectedSection, baseline],
    captureWorkspace,
    { deep: true },
);
let libraryTimer,
    libraryRefreshing = false;
async function refreshLibrary() {
    if (libraryRefreshing || busy.value || document.hidden) return;
    libraryRefreshing = true;
    const generation = libraryGeneration;
    try {
        const data = await api("/studio/library", "GET", undefined, {
            signal: AbortSignal.timeout(10000),
        });
        if (generation !== libraryGeneration) return;
        items.value = data.items.map((item) => identifiedItem(item));
        logos.value = data.logos;
        if (!bookmarking.value.size)
            songBookmarks.value = new Set(data.songBookmarks || []);
    } catch {
    } finally {
        libraryRefreshing = false;
    }
}
onMounted(() => {
    libraryTimer = setInterval(refreshLibrary, 5000);
    window.addEventListener("click", closeProfile);
    window.addEventListener("beforeunload", beforeLeave);
    window.addEventListener("scroll", rememberPageScroll, { passive: true });
    restoreScroll();
});
onUnmounted(() => {
    clearInterval(libraryTimer);
    window.removeEventListener("click", closeProfile);
    window.removeEventListener("beforeunload", beforeLeave);
    window.removeEventListener("scroll", rememberPageScroll);
});
</script>
<template>
    <main
        ref="studioRoot"
        class="studio-app"
        :class="{ 'dark-mode': darkMode }"
        @scroll.capture="rememberScroll"
    >
        <Head title="Control room" />
        <TeamMembers v-if="teamOpen" @close="teamOpen = false" />
        <header class="topbar">
            <a
                href="/"
                class="wordbrand"
                aria-label="CuePath home"
                title="CuePath — From cue to screen."
            >
                <BrandLogo /><span class="product-name">CuePath</span>
            </a>
            <nav class="top-navigation" aria-label="Main navigation">
                <details
                    v-for="group in navigationGroups"
                    :key="group.label"
                    class="navigation-group"
                    @keydown.esc.prevent="
                        $event.currentTarget.open = false;
                        $event.currentTarget.querySelector('summary').focus();
                    "
                >
                    <summary :class="{ active: group.keys.includes(kind) }">
                        {{ group.label }}<ChevronDown :size="14" /><span
                            v-if="group.keys.includes('ticker') && live?.ticker"
                            class="nav-status-dot"
                            aria-label="Ticker on"
                        ></span>
                    </summary>
                    <div class="navigation-dropdown">
                        <button
                            v-for="tab in tabs.filter((tab) =>
                                group.keys.includes(tab.key),
                            )"
                            :key="tab.key"
                            :aria-current="
                                kind === tab.key ? 'page' : undefined
                            "
                            @click="changeKind(tab.key)"
                        >
                            <component :is="tab.icon" :size="17" />{{ tab.label
                            }}<Check v-if="kind === tab.key" :size="14" />
                        </button>
                    </div>
                </details>
                <button
                    :class="{ active: kind === 'transcribe' }"
                    :data-capture-state="transcribeStatus"
                    :title="
                        transcribeSessionOn ? transcribeIndicator : 'Transcribe'
                    "
                    :aria-description="
                        transcribeSessionOn ? transcribeIndicator : undefined
                    "
                    :aria-current="kind === 'transcribe' ? 'page' : undefined"
                    @click="changeKind('transcribe')"
                >
                    <Mic :size="16" /><span
                        v-if="transcribeSessionOn"
                        class="capture-badge"
                        :class="{ paused: transcribeStatus === 'paused' }"
                        aria-hidden="true"
                    ></span
                    >Transcribe
                </button>
            </nav>
            <div class="top-actions">
                <button
                    class="icon-button obs-link-button"
                    aria-label="OBS output link"
                    title="OBS output link"
                    @click="modal = 'output'"
                >
                    <Link2 :size="19" />
                </button>
                <button
                    class="icon-button projector-link-button"
                    title="Open projector"
                    aria-label="Open projector"
                    @click="openProjector"
                >
                    <Cast :size="19" />
                </button>
                <button
                    class="icon-button"
                    title="Branding and transitions"
                    aria-label="Branding and transitions"
                    @click="openPreferences"
                >
                    <SlidersHorizontal :size="19" />
                </button>
                <span
                    v-if="notice && noticeArea === 'settings'"
                    class="inline-status"
                    role="status"
                    ><Check :size="13" />{{ notice }}</span
                >
                <span class="top-profile-divider" aria-hidden="true"></span>
                <details
                    ref="profileMenu"
                    class="profile-menu"
                    @toggle="profileToggled($event, 'header')"
                    @keydown.esc.stop.prevent="closeProfileMenu('header')"
                >
                    <summary aria-label="Profile menu" title="Profile menu">
                        <span class="user-avatar">{{
                            user?.name?.charAt(0).toUpperCase()
                        }}</span>
                    </summary>
                    <div class="profile-dropdown">
                        <button
                            :aria-pressed="darkMode"
                            @click="darkMode = !darkMode"
                        >
                            <component
                                :is="darkMode ? Sun : Moon"
                                :size="16"
                            />{{ darkMode ? "Light mode" : "Dark mode" }}
                        </button>
                        <strong>{{ user?.name }}</strong>
                        <button
                            v-if="user?.is_owner"
                            @click="
                                plan?.features?.team
                                    ? (teamOpen = true)
                                    : router.visit('/billing');
                                profileMenu.open = false;
                            "
                        >
                            <Users :size="16" />Team members
                        </button>
                        <button @click="router.visit('/companion')">
                            Phone companion
                        </button>
                        <button @click="router.visit('/billing')">
                            <CreditCard :size="16" />Plan and billing
                        </button>
                        <button
                            :disabled="transcribeBusy"
                            @click="router.post('/logout')"
                        >
                            <LogOut :size="16" />Sign out
                        </button>
                    </div>
                </details>
            </div>
        </header>
        <nav class="section-rail" aria-label="Content sections">
            <div class="rail-sections">
                <button
                    v-for="tab in tabs"
                    :key="tab.key"
                    :class="{ active: kind === tab.key }"
                    :data-capture-state="
                        tab.key === 'transcribe' ? transcribeStatus : undefined
                    "
                    :title="
                        tab.key === 'transcribe' && transcribeSessionOn
                            ? transcribeIndicator
                            : tab.label
                    "
                    :aria-description="
                        tab.key === 'transcribe' && transcribeSessionOn
                            ? transcribeIndicator
                            : undefined
                    "
                    :aria-label="tab.label"
                    :aria-current="kind === tab.key ? 'page' : undefined"
                    @click="changeKind(tab.key)"
                >
                    <component :is="tab.icon" :size="17" /><span
                        v-if="
                            (tab.key === 'transcribe' && transcribeSessionOn) ||
                            (tab.key === 'ticker' && live?.ticker)
                        "
                        class="capture-badge"
                        :class="{
                            paused:
                                tab.key === 'ticker'
                                    ? !live?.ticker?.playing
                                    : transcribeStatus === 'paused',
                        }"
                        :title="
                            tab.key === 'ticker'
                                ? 'Ticker on'
                                : transcribeIndicator
                        "
                        aria-hidden="true"
                    ></span
                    ><span class="rail-label">{{ tab.label }}</span>
                </button>
            </div>
            <div class="rail-utilities">
                <button
                    class="rail-theme-toggle"
                    :aria-label="
                        darkMode
                            ? 'Switch to light mode'
                            : 'Switch to dark mode'
                    "
                    :title="
                        darkMode
                            ? 'Switch to light mode'
                            : 'Switch to dark mode'
                    "
                    :aria-pressed="darkMode"
                    @click="darkMode = !darkMode"
                >
                    <Contrast :size="20" />
                </button>
                <details
                    ref="railProfileMenu"
                    class="rail-profile-menu"
                    @toggle="profileToggled($event, 'rail')"
                    @keydown.esc.stop.prevent="closeProfileMenu('rail')"
                >
                    <summary
                        aria-label="Sidebar profile menu"
                        :title="user?.name || 'Account'"
                    >
                        <span class="rail-avatar">{{ userInitials }}</span>
                    </summary>
                    <div class="profile-dropdown">
                        <button
                            :aria-pressed="darkMode"
                            @click="darkMode = !darkMode"
                        >
                            <component
                                :is="darkMode ? Sun : Moon"
                                :size="16"
                            />{{ darkMode ? "Light mode" : "Dark mode" }}
                        </button>
                        <strong>{{ user?.name }}</strong>
                        <button
                            v-if="user?.is_owner"
                            @click="
                                plan?.features?.team
                                    ? (teamOpen = true)
                                    : router.visit('/billing');
                                railProfileMenu.open = false;
                            "
                        >
                            <Users :size="16" />Team members
                        </button>
                        <button @click="router.visit('/companion')">
                            Phone companion
                        </button>
                        <button @click="router.visit('/billing')">
                            <CreditCard :size="16" />Plan and billing
                        </button>
                        <button
                            :disabled="transcribeBusy"
                            @click="router.post('/logout')"
                        >
                            <LogOut :size="16" />Sign out
                        </button>
                    </div>
                </details>
            </div>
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
        </div>

        <PaidFeaturePreview v-if="featureLocked" :kind="kind" :live="live" />
        <section v-else class="workspace">
            <TickerWorkspace
                v-if="tickerMounted"
                v-show="kind === 'ticker'"
                ref="tickerWorkspace"
                :active="kind === 'ticker'"
                :live="live"
                :clock-offset="clockOffset"
                :busy="busy"
                :memory="workspace.ticker"
                @preview="tickerPreview = $event"
                @ready="tickerReady = $event"
                @live="mediaChanged"
            />
            <MediaWorkspace
                v-if="videoMounted"
                v-show="kind === 'video'"
                ref="videoWorkspace"
                kind="video"
                :active="kind === 'video'"
                :live="live"
                :busy="busy"
                :clock-offset="clockOffset"
                :memory="workspace.media.video"
                @preview="mediaPreviews.video = $event"
                @ready="mediaReady.video = $event"
                @live="mediaChanged"
                @send="publish"
            />
            <MediaWorkspace
                v-if="filesMounted"
                v-show="kind === 'file'"
                ref="filesWorkspace"
                kind="file"
                :active="kind === 'file'"
                :live="live"
                :busy="busy"
                :clock-offset="clockOffset"
                :memory="workspace.media.file"
                @preview="mediaPreviews.file = $event"
                @ready="mediaReady.file = $event"
                @live="mediaChanged"
                @send="publish"
            />
            <TranscribeWorkspace
                v-if="transcribeMounted"
                v-show="kind === 'transcribe'"
                :active="kind === 'transcribe'"
                ref="transcribeWorkspace"
                :branding="branding"
                :logos="logos"
                :busy="busy"
                :live-snapshot="live?.snapshot"
                @preview="transcribePreview = $event"
                @ready="transcribeReady = $event"
                @send="publish"
                @session-state="transcribeBusy = $event"
                @capture-state="transcribeStatus = $event"
                @open="changeKind('transcribe')"
            />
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
            <aside
                v-if="
                    ![
                        'bible',
                        'transcribe',
                        'video',
                        'file',
                        'ticker',
                    ].includes(kind)
                "
                class="library panel"
                :class="{
                    'song-editor-open': libraryView === 'editor',
                }"
            >
                <div class="panel-heading">
                    <div>
                        <p class="eyebrow">YOUR LIBRARY</p>
                        <h2>{{ activeTab.label }}</h2>
                    </div>
                    <span class="count">{{ filtered.length }}</span>
                </div>
                <div v-if="libraryView !== 'editor'" class="search-box">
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
                <nav
                    class="song-library-filters"
                    :aria-label="
                        kind === 'song'
                            ? 'Song library filter'
                            : 'Group library filter'
                    "
                >
                    <button
                        :aria-pressed="libraryView === 'all'"
                        @click="
                            onlyBookmarks = false;
                            libraryView = 'all';
                        "
                    >
                        {{ kind === "song" ? "All songs" : "All groups" }}
                    </button>
                    <button
                        :aria-pressed="libraryView === 'bookmarked'"
                        @click="
                            onlyBookmarks = true;
                            libraryView = 'bookmarked';
                        "
                    >
                        <Bookmark :size="13" />Bookmarked
                    </button>
                    <button
                        aria-label="Editor"
                        :aria-description="
                            (
                                kind === 'song'
                                    ? workspace.songEditor.dirty
                                    : groupLibraryEditor?.dirty
                            )
                                ? 'Unsaved draft'
                                : undefined
                        "
                        :aria-pressed="libraryView === 'editor'"
                        @click="libraryView = 'editor'"
                    >
                        Editor<span
                            v-if="
                                kind === 'song'
                                    ? workspace.songEditor.dirty
                                    : groupLibraryEditor?.dirty
                            "
                            class="editor-draft-dot"
                            aria-label="Unsaved draft"
                        ></span>
                    </button>
                </nav>
                <button
                    v-if="libraryView === 'editor'"
                    class="new-item"
                    :disabled="kind === 'song' && songEditorSession.saving"
                    @click="newItem"
                >
                    <Plus :size="18" />Create
                    {{ grouped ? "group" : "song" }}
                </button>
                <a
                    v-if="kind === 'song' && libraryView === 'editor'"
                    class="song-import-link text-button"
                    href="/studio/songs/import"
                    target="_blank"
                    rel="noopener"
                    ><Upload :size="15" />Import songs</a
                >
                <ContentLibraryEditor
                    v-if="grouped"
                    v-show="libraryView === 'editor'"
                    :key="kind"
                    ref="groupLibraryEditor"
                    :kind="kind"
                    :memory="groupEditorMemory"
                    :session="groupEditorSessions[kind]"
                    :branding="branding"
                    :commit="songContentSaved"
                    :remove="libraryItemRemoved"
                    @cancel="libraryView = 'all'"
                />
                <SongLibraryEditor
                    v-if="kind === 'song'"
                    v-show="libraryView === 'editor'"
                    ref="songLibraryEditor"
                    :memory="workspace.songEditor"
                    :branding="branding"
                    :session="songEditorSession"
                    :commit="songContentSaved"
                    @cancel="libraryView = onlyBookmarks ? 'bookmarked' : 'all'"
                />
                <div
                    v-show="libraryView !== 'editor'"
                    class="library-items"
                    data-memory-scroll="library"
                >
                    <div
                        v-for="item in filtered"
                        :key="item.id"
                        class="library-row"
                    >
                        <button
                            class="library-item"
                            :class="{ selected: draft.id === item.id }"
                            @click="loadItem(item)"
                        >
                            <span class="item-symbol"
                                ><component
                                    :is="activeTab.icon"
                                    :size="18" /></span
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
                            ><ChevronRight v-if="kind !== 'song'" :size="14" />
                        </button>
                        <button
                            class="icon-button library-edit"
                            :data-item-id="item.id"
                            :aria-label="`Edit ${item.title}`"
                            :title="
                                kind === 'song' ? 'Edit song' : 'Edit group'
                            "
                            :disabled="busy || songEditorSession.saving"
                            @click="editLibraryItem(item)"
                        >
                            <Pencil :size="16" />
                        </button>
                        <button
                            class="icon-button song-bookmark"
                            :class="{ bookmarked: songBookmarks.has(item.id) }"
                            :aria-label="`Bookmark ${item.title}`"
                            :title="
                                songBookmarks.has(item.id)
                                    ? 'Remove bookmark'
                                    : 'Bookmark song'
                            "
                            :aria-pressed="songBookmarks.has(item.id)"
                            :disabled="bookmarking.has(item.id)"
                            @click="toggleBookmark(item)"
                        >
                            <Bookmark
                                :size="15"
                                :fill="
                                    songBookmarks.has(item.id)
                                        ? 'currentColor'
                                        : 'none'
                                "
                            />
                        </button>
                    </div>
                    <div v-if="!filtered.length" class="library-empty">
                        <component :is="activeTab.icon" :size="28" />
                        <h3>
                            {{
                                libraryView === "bookmarked"
                                    ? "No bookmarks yet"
                                    : query
                                      ? "Nothing found"
                                      : "A fresh canvas"
                            }}
                        </h3>
                        <p>
                            {{
                                libraryView === "bookmarked"
                                    ? "Bookmark items from the library to find them here."
                                    : query
                                      ? "Try another search."
                                      : `Create your first ${grouped ? "group" : "song"} and save it here for next time.`
                            }}
                        </p>
                    </div>
                </div>
                <div v-if="libraryView !== 'editor'" class="library-note">
                    <span class="tiny-dot"></span> Saved items are ready to
                    reuse.
                </div>
            </aside>
            <section
                v-if="
                    ![
                        'bible',
                        'transcribe',
                        'video',
                        'file',
                        'ticker',
                    ].includes(kind)
                "
                class="editor panel"
                :class="{
                    'song-editor': kind === 'song',
                    'song-editing': kind === 'song' && songEditing,
                }"
            >
                <div class="panel-heading presentation-heading">
                    <div class="presentation-title">
                        <h2>
                            {{
                                draft.id
                                    ? draft.title
                                    : grouped
                                      ? "Choose a group"
                                      : "Choose a song"
                            }}
                        </h2>
                        <p
                            v-if="kind === 'song' && draft.artist"
                            class="presentation-artist"
                        >
                            {{ draft.artist }}
                        </p>
                        <p v-else-if="grouped" class="presentation-artist">
                            {{ activeTab.label }} · {{ entries.length }} items
                        </p>
                    </div>
                    <span
                        v-if="appearanceStatus"
                        class="appearance-status"
                        role="status"
                        >{{ appearanceStatus }}</span
                    >
                    <span class="unsaved" v-if="dirty || entryFormDirty"
                        >Unsaved</span
                    >
                </div>
                <details class="display-controls-shell" :open="!songEditing">
                    <summary v-show="songEditing">Display options</summary>
                    <DisplayControls
                        :model-value="draft.config"
                        @update:model-value="updateAppearance"
                        :logos="logos"
                        :branding="branding"
                        :formats="kind !== 'lower_third'"
                        :default-align="
                            kind === 'lower_third' ? 'left' : 'center'
                        "
                        :disabled="busy"
                    >
                        <label v-if="kind === 'lower_third'"
                            >Template<select
                                aria-label="Template"
                                :value="draft.config.template"
                                @change="
                                    updateAppearance({
                                        ...draft.config,
                                        template: $event.target.value,
                                    })
                                "
                            >
                                <option value="logo">With logo</option>
                                <option value="plain">Without logo</option>
                            </select></label
                        >
                        <button class="text-button" @click="fileInput.click()">
                            <Upload :size="15" />Upload a logo
                        </button>
                    </DisplayControls>
                </details>
                <div class="editor-scroll" data-memory-scroll="editor">
                    <GroupEntries
                        presentation-only
                        v-if="grouped && draft.id"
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
                    <SongSlides
                        ref="songEditor"
                        v-if="kind === 'song' && draft.id"
                        presentation-only
                        :key="`${draft.id || 'new'}:${entriesKey}`"
                        :item="draft"
                        :selected="selectedSection"
                        :busy="busy"
                        :save-lyrics="saveSongLyrics"
                        @editing="songEditing = $event"
                        :is-live="entryIsLive"
                        @send="publishEntry"
                        @reorder="reorderSong"
                        @select="selectedSection = $event"
                        @dirty="entryFormDirty = $event"
                    />
                </div>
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
                                    (kind === 'bible' && !bibleReady) ||
                                    (kind === 'transcribe' &&
                                        !transcribeReady) ||
                                    (mediaActive && !mediaReady[kind]) ||
                                    (kind === 'ticker' && !tickerReady)
                                "
                                @click="publish()"
                            >
                                Send to Live <ArrowRight :size="14" />
                            </button>
                        </div>
                    </div>
                    <GraphicStage
                        :snapshot="preview"
                        :ticker="previewTicker"
                        :background="previewBackground"
                        @media-metadata="
                            mediaActive &&
                            (kind === 'video'
                                ? videoWorkspace
                                : filesWorkspace
                            )?.rememberMetadata($event)
                        "
                        :clock-offset="clockOffset"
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
                                :class="{
                                    on:
                                        live?.snapshot ||
                                        live?.background ||
                                        live?.ticker,
                                }"
                            ></span
                            >Live
                        </h2>
                        <div
                            class="monitor-header-actions"
                            :class="{ 'ticker-actions': !!live?.ticker }"
                        >
                            <span class="monitor-kind">{{ liveKind }}</span>
                            <span
                                class="live-label"
                                :class="{
                                    on:
                                        live?.snapshot ||
                                        live?.background ||
                                        live?.ticker,
                                }"
                                >{{
                                    live?.snapshot ||
                                    live?.background ||
                                    live?.ticker
                                        ? "ON AIR"
                                        : "CLEAR"
                                }}</span
                            >
                            <button
                                v-if="live?.ticker"
                                class="clear-button"
                                :disabled="busy"
                                @click="stopTicker"
                            >
                                <Square :size="13" />Stop ticker
                            </button>
                            <button
                                v-if="live?.background"
                                class="clear-button"
                                :disabled="busy"
                                @click="stopBackground"
                            >
                                <Square :size="13" />Stop background
                            </button>
                            <button
                                class="clear-button"
                                :disabled="busy || !live?.snapshot"
                                @click="clear"
                            >
                                <Square :size="13" />{{
                                    live?.background || live?.ticker
                                        ? "Clear text"
                                        : "Clear Live"
                                }}
                            </button>
                        </div>
                    </div>
                    <GraphicStage
                        :snapshot="live?.snapshot"
                        :ticker="live?.ticker"
                        :background="live?.background"
                        :prepared="live?.prepared_media"
                        :clock-offset="clockOffset"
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
                    ><span>{{
                        live?.ticker
                            ? "Ticker on · graphics independent"
                            : "One item at a time"
                    }}</span>
                </footer>
            </section>
        </section>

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
                <p
                    v-if="notice && noticeArea === 'modal'"
                    class="inline-status"
                    role="status"
                >
                    <Check :size="13" />{{ notice }}
                </p>
                <p v-if="error" class="error" role="alert">{{ error }}</p>
            </section>
        </div>
    </main>
</template>

<style scoped>
.ticker-actions {
    flex-wrap: wrap;
    justify-content: flex-end;
}
.ticker-actions .live-label {
    white-space: nowrap;
    flex: none;
}
</style>
