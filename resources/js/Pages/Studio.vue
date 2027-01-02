<script setup>
import OutputSessionControls from "../Components/OutputSessionControls.vue";
import OpenInCompanion from "../Components/OpenInCompanion.vue";
import ProductionControls from "../Components/ProductionControls.vue";
import { useOutputLinkCopy } from "../lib/output-link-copy";
import CuePathGlyph from "../Components/CuePathGlyph.vue";
import ProgrammeStream from "../Components/ProgrammeStream.vue";
import ProgrammeOutputs from "../Components/ProgrammeOutputs.vue";
import ProjectorLauncher from "../Components/ProjectorLauncher.vue";
import BrandLogo from "../Components/BrandLogo.vue";
import StudioPopover from "../Components/StudioPopover.vue";
import ThemePicker from "../Components/ThemePicker.vue";
import { readBrowserValue } from "../lib/browser-storage";
import "../../css/studio-theme.css";
import { ref, computed, provide, watch, onMounted, onUnmounted, nextTick } from "vue";
import { Head, router } from "@inertiajs/vue3";
import {
    CreditCard,
    Bookmark,
    Pencil,
    ChevronDown,
    Users,
    Plus,
    Search,
    ArrowRight,
    Copy,
    Trash2,
    Save,
    Settings,
    Smartphone,
    Link2,
    Upload,
    Monitor,
    LogOut,
    X,
    Check,
    ChevronRight,
    Square,
    RefreshCw,
    PanelBottom,
    LayoutTemplate,
} from "lucide-vue-next";
import TickerWorkspace from "../Components/TickerWorkspace.vue";
import TeamMembers from "../Components/TeamMembers.vue";
import StudioAudioPanel from "../Components/StudioAudioPanel.vue";
import { useStudioAudio } from "../lib/use-studio-audio";
import LiveVideoStill from "../Components/LiveVideoStill.vue";
import GraphicStage from "../Components/GraphicStage.vue";
import MonitorPlaybackControls from "../Components/MonitorPlaybackControls.vue";
const audibleMonitor = ref("");
import DisplayControls from "../Components/DisplayControls.vue";
import ScreenFormats from "../Components/ScreenFormats.vue";
import PaidFeaturePreview from "../Components/PaidFeaturePreview.vue";
import GroupEntries from "../Components/GroupEntries.vue";
import SongSlides from "../Components/SongSlides.vue";
import ContentLibraryEditor from "../Components/ContentLibraryEditor.vue";
import SongLibraryEditor from "../Components/SongLibraryEditor.vue";
import LiveInputsWorkspace from "../Components/LiveInputsWorkspace.vue";
import MediaWorkspace from "../Components/MediaWorkspace.vue";
import TranscribeWorkspace from "../Components/TranscribeWorkspace.vue";
import BibleWorkspace from "../Components/BibleWorkspace.vue";
import {
    blankItem,
    copy,
    snapshotFor,
    savedGroupContent,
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
import { configureSaveTracking, saveStatus, liveUncertain, confirmLiveChecked } from "../lib/save-tracking";
import { api } from "../lib/api";
import { useInternetSpeed } from "../lib/internet-speed";
import { useLiveFeed } from "../lib/feed";
import { stillSlideshow, mediaPosition } from "../lib/media";
import { usePreviewBackground } from "../lib/preview-background";
const streamControls = ref(null);
const recorderControls = ref(null);
provide("streamControls", streamControls);
provide("recorderControls", recorderControls);
const props = defineProps({
    audioTransportAvailable: Boolean,
    canSelectLogo: Boolean,
    preparedBibleEditions: Array,
    items: Array,
    songBookmarks: { type: Array, default: () => [] },
    logos: Array,
    branding: Object,
    live: Object,
    outputToken: String,
    outputUrl: String,
    tvUrl: String,
    tvPairUrl: String,
    castReceiverId: String,
    localRecordingEnabled: Boolean,
    settings: Object,
    user: Object,
    plan: Object,
});
configureSaveTracking(props.user, (id) => api(`/studio/save-receipts/${encodeURIComponent(id)}`));
const { state: workspace, storageStatus, flush: flushWorkspace } = useWorkspace(props.user);
const studioQuery = new URLSearchParams(location.search);
const requestedKind = studioQuery.get("section");
const companionEntry = studioQuery.get("from") === "companion" &&
    ["song", "excerpt", "lower_third", "ticker", "bible", "video", "file"].includes(requestedKind);
const landing = companionEntry ? Object.fromEntries(studioQuery) : {};
const freeWorkspace = computed(() => props.plan?.plan === "free");
provide("companionAvailable", computed(() => props.plan?.features?.companion ?? !freeWorkspace.value));
const lostCameraAccess = ref(false);
const liveInputsAllowed = ref(props.plan?.features?.live_inputs === true);
watch(() => props.plan?.features?.live_inputs, value => { liveInputsAllowed.value = value === true; });
const initialChoice = freeWorkspace.value
    ? "bible"
    : companionEntry ? requestedKind
    : requestedKind === "live_input"
      ? "live_input"
      : requestedKind === "song" ||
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
    "live_input",
    "file",
    "ticker",
].includes(initialChoice)
    ? initialChoice
    : "lower_third";
const featureLocked = computed(
    () =>
        (kind.value === "live_input" && !liveInputsAllowed.value) ||
        (freeWorkspace.value && kind.value !== "bible") ||
        props.plan?.features?.[
            kind.value === "live_input" ? "live_inputs" : kind.value
        ] === false,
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
const savedTheme = readBrowserValue("cuepath-theme", "-theme");
const theme = ref(
    ["light", "dark", "aurora"].includes(savedTheme) ? savedTheme : "light",
);
function selectTheme(value) {
    if (!["light", "dark", "aurora"].includes(value)) return;
    theme.value = value;
}
watch(theme, (value) => {
    try {
        localStorage.setItem("cuepath-theme", value);
    } catch {
        /* The theme still works when browser storage is blocked. */
    }
});
const appearanceStatus = ref("");
const appearanceQueues = new Map();
function saveWorshipBackground(background, source) {
    return run(async () => {
        libraryGeneration++;
        try {
            const result = await api("/studio/worship-background", "PUT", { background, source });
            branding.value = { ...branding.value, worship_background: result.background };
        } finally {
            libraryGeneration++;
        }
    }, "Songs and Bible background saved.");
}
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
                    appearanceStatus.value = failure.status && failure.status < 500
                        ? "Appearance save rejected"
                        : "Appearance save unconfirmed";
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
function libraryContentSaved(item) {
    const saved = identifiedItem(
        item,
        items.value.find((current) => current.id === item.id),
    );
    libraryGeneration++;
    items.value = [
        saved,
        ...items.value.filter((saved) => saved.id !== item.id),
    ];
    if (saved.kind === "song") {
        songLibraryView.value = "all";
        onlyBookmarks.value = false;
    } else {
        workspace.groupEditors[saved.kind].view = "all";
    }
    if (kind.value !== saved.kind) return;
    const update = savedGroupContent(draft.value, saved, selectedEntry.value);
    if (!update) return;
    draft.value = { ...draft.value, ...copy(update.content) };
    baseline.value = JSON.stringify({
        ...JSON.parse(baseline.value || "{}"),
        ...update.content,
    });
    selectedEntry.value = update.index;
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
    { label: "Media", keys: ["video", "live_input", "file"] },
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
    confirmRotation = ref(false),
    linkReplaced = ref(false),
    token = ref(props.outputToken),
    outputUrl = ref(props.outputUrl),
    preferences = ref({}),
    fileInput = ref(null);
const {
    state: live,
    audienceClosed,
    connection,
    responseState,
    reachable,
    clockOffset,
    programmeBuffer,
} = useLiveFeed(
    () => `/output/${token.value}/state?buffer=1&studio_monitor=1`,
    token,
    props.settings,
    props.live,
);
provide("internetSpeed", useInternetSpeed());
const browserOnline = ref(navigator.onLine);
function refreshConnectionState() {
    browserOnline.value = navigator.onLine;
}
onMounted(() => {
    window.addEventListener("online", refreshConnectionState);
    window.addEventListener("offline", refreshConnectionState);
});
onUnmounted(() => {
    window.removeEventListener("online", refreshConnectionState);
    window.removeEventListener("offline", refreshConnectionState);
});
provide("studioConnectionState", computed(() => browserOnline.value ? responseState.value : "offline"));
const liveInputDescriptors = ref({});
function liveInputPreview(value) {
    liveInputsPreview.value = value;
    if (value) liveInputDescriptors.value[value.id] = value;
    mediaPreviews.value.live_input = value
        ? {
              id: value.id,
              title: value.name,
              kind: "live_input",
              source: "live_input",
              muted: true,
              volume: 0,
          }
        : null;
}
const liveInputsPreview = ref(null),
    liveInputsWorkspace = ref(null);
const liveInputsMounted = ref(initialKind === "live_input");
watch(kind, (value) => {
    if (value === "live_input") liveInputsMounted.value = true;
});
const audioSetupOpen = ref(false);
const studioAudio = useStudioAudio(live, mediaChanged, audibleMonitor);
const tabs = [
    {
        key: "lower_third",
        label: "Lower thirds",
        description: "Names, titles & introductions",
    },
    {
        key: "excerpt",
        label: "Excerpts",
        description: "Scripture, quotes & key moments",
    },
    {
        key: "song",
        label: "Songs",
        description: "Lyrics, verses & choruses",
    },
    {
        key: "bible",
        label: "Bible",
        description: "Scripture · read-only translations",
    },
];
tabs.push({
    key: "transcribe",
    label: "Transcribe",
    description: "Transcribe meetings live and edit captions before they go on screen",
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
        key: "live_input",
        label: "Live Inputs",
        description: "VDO.Ninja and camera / capture card pictures",
    },
    {
        key: "ticker",
        label: "Ticker",
        description: "Scrolling announcements · independent live layer",
    },
    {
        key: "video",
        label: "Video",
        description: "Videos and images · account-controlled playback",
    },
    {
        key: "file",
        label: "Files",
        description: "PDF pages and published presentations",
    },
);
const tickerMounted = ref(initialKind === "ticker"),
    tickerWorkspace = ref(null),
    tickerPreview = ref(null),
    tickerReady = ref(false);
const avatarUrl = ref(props.user.profile_photo_url);
const hasUploadedPhoto = ref(props.user.has_uploaded_photo);
const personalPhotoInput = ref(null);
const photoBusy = ref(false);
const photoError = ref("");
async function updatePersonalPhoto(file) {
    if (photoBusy.value) return;
    photoBusy.value = true;
    photoError.value = "";
    try {
        const body = new FormData();
        if (file) body.append("photo", file);
        const result = await api("/profile/photo", file ? "POST" : "DELETE", file ? body : undefined);
        avatarUrl.value = result.profile_photo_url;
        hasUploadedPhoto.value = result.has_uploaded_photo;
    } catch (e) {
        photoError.value = e.message;
    } finally {
        photoBusy.value = false;
        personalPhotoInput.value.value = "";
    }
}
const failedAvatar = ref(null);
watch(avatarUrl, () => { failedAvatar.value = null; });
const overlayDraft = ref(null);
const overlaySettings = computed(() => overlayDraft.value || live.value?.logo_overlay || {
    enabled: false, logo_id: branding.value.logo_id || null, corner: "top-right", avoid_ticker: true,
});
const previewLogo = computed(() => ({
    ...overlaySettings.value,
    url: logos.value.find(logo => logo.id === Number(overlaySettings.value.logo_id))?.url || null,
}));
function changeOverlay(field, value) {
    overlayDraft.value = { ...overlaySettings.value, [field]: value };
}
async function sendOverlay() {
    const { enabled, logo_id, corner, avoid_ticker } = overlaySettings.value;
    await run(async () => {
        const next = await api("/studio/branding/overlay", "PUT", { enabled, logo_id, corner, avoid_ticker });
        if (next.revision >= (live.value?.revision || 0)) live.value = next;
        overlayDraft.value = null;
    }, "Logo updated.", "settings");
}
const previewTickerCleared = ref(false);
watch(
    () => tickerPreview.value?.group_id,
    () => {
        previewTickerCleared.value = false;
    },
);
const previewTickerAvailable = computed(() => Boolean(
    kind.value === "ticker" ? tickerPreview.value : live.value?.ticker,
));
const previewTicker = computed(() =>
    previewTickerCleared.value
        ? null
        : kind.value === "ticker"
          ? tickerPreview.value
          : live.value?.ticker
            ? { ...live.value.ticker, playing: false, preview_static: true }
            : null,
);
const videoMounted = ref(initialKind === "video"),
    filesMounted = ref(initialKind === "file");
const videoWorkspace = ref(null),
    filesWorkspace = ref(null);
const mediaPreviews = ref({ video: null, file: null, live_input: null }),
    mediaReady = ref({ video: false, file: false, live_input: false });
const mediaActive = computed(() =>
    ["video", "file", "live_input"].includes(kind.value),
);
workspace.media ||= { video: {}, file: {} };
workspace.ticker ||= {};
watch(kind, (value) => {
    if (value === "ticker") tickerMounted.value = true;
    if (value === "video") videoMounted.value = true;
    if (value === "file") filesMounted.value = true;
});

const previewTextCleared = ref(false);
const previewTextStyle = ref({});
const previewFitStorageKey = `cuepath:preview-fit:${props.user.id}`;
function savedPreviewFit() {
    try {
        const saved = localStorage.getItem(previewFitStorageKey);
        return ["contain", "cover"].includes(saved) ? saved : "contain";
    } catch {
        return "contain";
    }
}
const previewBackgroundFit = ref(savedPreviewFit());
function setPreviewFit(event) {
    const value = event.target.value;
    if (!["contain", "cover"].includes(value)) return;
    previewBackgroundFit.value = value;
    try {
        localStorage.setItem(previewFitStorageKey, value);
    } catch {
        // Keep the selected fit for this session when browser storage is unavailable.
    }
    if (pinnedPreviewBackground.value)
        pinnedPreviewBackground.value = {
            ...pinnedPreviewBackground.value,
            fit: value,
        };
}
function setPreviewLayout(value) {
    if (kind.value === "bible") bibleWorkspace.value?.setLayout(value);
    else if (kind.value === "transcribe")
        transcribeWorkspace.value?.setLayout(value);
    else if (mediaActive.value || kind.value === "ticker")
        previewTextStyle.value.layout = value;
    else draft.value.config = { ...draft.value.config, layout: value };
}
function compositionPayload() {
    const background = previewBackgroundOverride.value;
    return {
        clear_text: previewTextCleared.value,
        clear_ticker: previewTickerCleared.value,
        ...(previewBackground.value
            ? { background_fit: previewBackground.value.fit || "contain" }
            : {}),
        ...(preview.value
            ? {
                  text_style: {
                      transparent: !!preview.value.transparent,
                      layout: preview.value.layout,
                  },
              }
            : {}),
        ...(background !== undefined
            ? {
                  background: background
                      ? {
                            ...(background.kind === "live_input"
                                ? { input_id: background.id }
                                : { asset_id: background.id }),
                            fit: previewBackgroundFit.value,
                            ...(background.kind !== "live_input"
                                ? {
                                      page: background.page || 1,
                                      position: mediaPosition(
                                          background,
                                          Date.now(),
                                      ),
                                      playing: !!background.playing,
                                      loop: !!background.loop,
                                      muted: !!background.muted,
                                      volume: background.volume ?? 1,
                                  }
                                : {}),
                        }
                      : null,
              }
            : {}),
    };
}
const stillBackground = ref(null);
watch(
    [
        kind,
        () => live.value?.background?.playback_id,
        () => live.value?.background?.hidden,
    ],
    () => {
        stillBackground.value = stillSlideshow(
            live.value?.background,
            Date.now() + clockOffset.value,
        );
    },
    { immediate: true },
);
const selectedPreviewMedia = computed(
    () => mediaPreviews.value[kind.value] || null,
);
const fallbackPreviewBackground = computed(() =>
    live.value?.background?.kind === "slideshow"
        ? stillBackground.value
        : live.value?.background,
);
const {
    pinned: pinnedPreviewBackground,
    source: sourcePreviewBackground,
    enabled: previewBackgroundEnabled,
    available: previewBackgroundAvailable,
    override: previewBackgroundOverride,
    toggle: togglePreviewBackground,
} = usePreviewBackground({
    mediaActive,
    selection: selectedPreviewMedia,
    fallback: fallbackPreviewBackground,
});
const previewBackground = computed(() =>
    sourcePreviewBackground.value
        ? {
              ...sourcePreviewBackground.value,
              ...(previewBackgroundFit.value
                  ? { fit: previewBackgroundFit.value }
                  : {}),
          }
        : null,
);

const liveStage = ref(null);
const previewMotion = ref(false);
const livePreviewSession = computed(() => {
    const background = live.value?.background;
    const preview = previewBackground.value;
    if (!background?.playback_id || !["video", "live_input"].includes(background.kind)) return null;
    return preview?.kind === background.kind && preview.id === background.id
        ? background.playback_id : null;
});
watch(livePreviewSession, () => { previewMotion.value = false; });
const showVideoStill = computed(() => !!livePreviewSession.value && !previewMotion.value);
const previewCamera = computed(() => previewBackground.value?.kind === "live_input"
    ? liveInputDescriptors.value[previewBackground.value.id] : null);
const canMonitorPreview = computed(() => {
    if (previewCamera.value?.stream) return !previewCamera.value.audioMuted;
    return !showVideoStill.value && ["video", "live_input"].includes(previewBackground.value?.kind);
});
watch(canMonitorPreview, available => {
    if (!available && audibleMonitor.value === "preview") audibleMonitor.value = "";
});

function mediaChanged(next) {
    if (next.revision >= (live.value?.revision || 0)) live.value = next;
}
async function stopTicker() {
    await run(async () =>
        mediaChanged(await api("/studio/ticker/live", "DELETE")),
    );
}
const previewProgress = ref(null);
const liveProgress = ref(null);
let stopPendingTake = false;
let takeRequest;
function stopConfirmedTake(background) {
    if (!stopPendingTake || !takeRequest || background?.take_request_id !== takeRequest) return;
    stopPendingTake = false;
    return stopPlayback(background.playback_id);
}
watch(() => live.value?.background, stopConfirmedTake);
const stoppingVideo = ref(false);
const sendingVideo = ref(false);
async function stopBackground() {
    if (sendingVideo.value) {
        stopPendingTake = true;
        stoppingVideo.value = true;
        return stopConfirmedTake(live.value?.background);
    }
    return stopPlayback(live.value?.background?.playback_id);
}
async function stopPlayback(id) {
    if (!id && !live.value?.background) return;
    stoppingVideo.value = true;
    try {
        mediaChanged(await api("/studio/media/live", "DELETE", id ? { playback_id: id } : {}));
    } catch (failure) {
        error.value = failure.status ? failure.message : "Stop unconfirmed. Check Live before trying again.";
    } finally {
        stoppingVideo.value = false;
    }
}
async function controlLiveVideo(action, extra = {}) {
    const background = live.value?.background;
    if (background?.kind !== "video") return;
    await run(async () =>
        mediaChanged(
            await api("/studio/media/live", "PATCH", {
                asset_id: background.id,
                playback_id: background.playback_id,
                action,
                ...extra,
            }),
        ),
    );
}
watch(
    [
        () => mediaPreviews.value.video?.id,
        kind,
    ],
    () => {
        if (audibleMonitor.value === "preview") audibleMonitor.value = "";
    },
);
async function toggleBackgroundHidden(event) {
    const background = live.value?.background;
    if (!background) return;
    const hidden = event.target.checked;
    await run(async () =>
        mediaChanged(
            await api(
                background.kind === "live_input"
                    ? "/studio/live-inputs/live"
                    : "/studio/media/live",
                "PATCH",
                {
                    ...(background.kind === "live_input"
                        ? { input_id: background.id }
                        : { asset_id: background.id, action: "settings" }),
                    playback_id: background.playback_id,
                    hidden,
                },
            ),
        ),
    );
}
function setPreviewTransparent(event) {
    const value = event.target.checked;
    if (mediaActive.value || kind.value === "ticker")
        previewTextStyle.value.transparent = value;
    else if (kind.value === "bible")
        bibleWorkspace.value?.setTransparent(value);
    else if (kind.value === "transcribe")
        transcribeWorkspace.value?.setTransparent(value);
    else draft.value.config = { ...draft.value.config, transparent: value };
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
        ![
            "bible",
            "transcribe",
            "video",
            "live_input",
            "file",
            "ticker",
        ].includes(kind.value) &&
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
    if (s.kind === "song" && branding.value.worship_background) s.background = branding.value.worship_background;
    s.logo_id = branding.value.logo_id;
    s.logo_url =
        logos.value.find((l) => l.id === Number(s.logo_id))?.url || null;
    return s;
});
const contentPreview = computed(() =>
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
const preview = computed(() =>
    previewTextCleared.value
        ? null
        : contentPreview.value
          ? {
                ...contentPreview.value,
                ...(mediaActive.value || kind.value === "ticker"
                    ? previewTextStyle.value
                    : {}),
            }
          : null,
);
watch(
    [kind, () => contentPreview.value?.body, () => contentPreview.value?.name],
    () => {
        previewTextCleared.value = false;
        previewTextStyle.value = {};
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
              : live.value?.logo_overlay?.enabled ? "Logo overlay" : "Output clear"),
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
        ![
            "bible",
            "transcribe",
            "video",
            "live_input",
            "file",
            "ticker",
        ].includes(kind.value)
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
    if (
        ["transcribe", "video", "live_input", "file", "ticker"].includes(
            kind.value,
        )
    ) {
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
    if (!featureLocked.value) restoreSection();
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
    area = "editor",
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
        config: { ...copy(draft.value.config), logo_id: branding.value.logo_id ?? null },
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
    if (snapshot.kind === "song" && branding.value.worship_background) snapshot.background = branding.value.worship_background;
    snapshot.logo_id = branding.value.logo_id;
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
    if (featureLocked.value) return;
    if (kind.value === "live_input") {
        await run(() =>
            liveInputsWorkspace.value.publish(
                undefined,
                previewBackgroundFit.value || "contain",
            ),
        );
        return;
    }
    if (
        previewBackground.value?.kind === "live_input" &&
        (live.value?.background?.id !== previewBackground.value.id ||
            live.value?.background?.kind !== "live_input" ||
            live.value?.background?.status !== "live")
    ) {
        try {
            await liveInputsWorkspace.value.publish(
                previewBackground.value.id,
                previewBackgroundFit.value || "contain",
            );
        } catch (e) {
            error.value = e.message;
            return;
        }
    }
    await nextTick();
    if (busy.value) return;
    sendingVideo.value = kind.value === "video" && selectedPreviewMedia.value?.kind === "video";
    takeRequest = sendingVideo.value ? crypto.randomUUID() : null;
    stopPendingTake = false;
    await run(async () => {
        const next =
            kind.value === "ticker"
                ? await tickerWorkspace.value.publish(compositionPayload())
                : mediaActive.value
                  ? await (
                        kind.value === "video"
                            ? videoWorkspace.value
                            : filesWorkspace.value
                    ).publish(compositionPayload(), takeRequest)
                  : kind.value === "transcribe"
                    ? await transcribeWorkspace.value.publish(
                          bibleSelection?.id ? bibleSelection : undefined,
                          compositionPayload(),
                      )
                    : kind.value === "bible"
                      ? await bibleWorkspace.value.publish(
                            bibleSelection?.verses ? bibleSelection : undefined,
                            compositionPayload(),
                        )
                      : await api("/studio/live", "POST", {
                            ...payload(),
                            composition: compositionPayload(),
                        });
        mediaChanged(next);
        await stopConfirmedTake(next.background);
    });
    if (stopPendingTake) stoppingVideo.value = false;
    takeRequest = null;
    sendingVideo.value = false;
}
async function clear() {
    await run(async () => {
        const next = await api("/studio/live", "DELETE");
        if (next.revision >= (live.value?.revision || 0)) live.value = next;
    });
}
provide("workspaceLogoDisabled", computed(() => !props.canSelectLogo || busy.value));
async function persistWorkspaceLogo(id) {
    libraryGeneration++;
    try {
        const result = await api("/studio/branding", "PATCH", { logo_id: id });
        branding.value = result.branding;
    } finally {
        libraryGeneration++;
    }
}
function selectWorkspaceLogo(id) {
    return run(() => persistWorkspaceLogo(id));
}
async function upload(event) {
    const file = event.target.files?.[0];
    if (!file) return;
    await run(async () => {
        const body = new FormData();
        body.append("logo", file);
        const logo = await api("/studio/logos", "POST", body);
        logos.value.unshift(logo);
        await persistWorkspaceLogo(logo.id);
    }, "Logo uploaded.");
    event.target.value = "";
}
const preferenceSection = ref("logo");
if (!props.canSelectLogo) openPreferences("brand");
function openPreferences(section) {
    preferenceSection.value = section;
    preferences.value = {
        ...copy(branding.value),
        fade_ms: live.value?.fade_ms ?? 300,
        reduced_motion: live.value?.reduced_motion ?? false,
    };

}
async function savePreferences() {
    await run(
        async () => {
            const result = await api(
                "/studio/branding",
                "PUT",
                { ...preferences.value, section: preferenceSection.value, logo_id: undefined },
            );
            branding.value = result.branding;
            live.value = {
                ...live.value,
                snapshot: result.snapshot,
                revision: result.revision,
                fade_ms: result.fade_ms,
                reduced_motion: result.reduced_motion,
            };

        },
        "Saved.",
        "settings",
    );
}
const programmeUrl = computed(() => new URL(outputUrl.value, location.origin).href);
const { manualCopy, manualLink, copyOutputLink } = useOutputLinkCopy();
function dismissOutputs() {
    confirmRotation.value = false;
    manualCopy.value = false;
}
async function copyLink() {
    notice.value = "";
    noticeArea.value = "output";
    error.value = "";
    if (await copyOutputLink(programmeUrl.value)) notice.value = "Live output link copied.";
}
async function regenerate() {
    await run(async () => {
        const result = await api("/studio/output/regenerate", "POST");
        token.value = result.token;
        outputUrl.value = result.url;
        confirmRotation.value = false;
        linkReplaced.value = true;
        manualCopy.value = false;
    }, "New live output link created. Update your browser sources.", "output");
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
if (companionEntry && kind.value === requestedKind && landing.item && !featureLocked.value) {
    const item = items.value.find(entry => entry.kind === requestedKind && String(entry.id) === landing.item);
    if (item) {
        loadItem(item);
        const index = Number(landing.index);
        const count = kind.value === "song" ? songSlides(draft.value).length : entries.value.length;
        if (Number.isInteger(index) && index >= 0 && index < count) {
            if (kind.value === "song") selectedSection.value = index;
            else selectedEntry.value = index;
        }
    }
}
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
        const data = await api("/studio/library?studio_presence=1", "GET", undefined, {
            signal: AbortSignal.timeout(10000),
        });
        if (generation !== libraryGeneration) return;
        if (typeof data.liveInputsAllowed === "boolean" && data.liveInputsAllowed !== liveInputsAllowed.value) {
            liveInputsAllowed.value = data.liveInputsAllowed;
            lostCameraAccess.value = !data.liveInputsAllowed;
            if (!data.liveInputsAllowed) {
                liveInputDescriptors.value = {};
                liveInputPreview(null);
                mediaReady.value.live_input = false;
                if (pinnedPreviewBackground.value?.kind === "live_input") pinnedPreviewBackground.value = null;
            }
            router.reload({ only: ["plan"] });
        }
        items.value = data.items.map((item) => identifiedItem(item));
        logos.value = data.logos;
        if (data.branding) branding.value = data.branding;
        else if (data.worshipBackground) branding.value = { ...branding.value, worship_background: data.worshipBackground };
        if (!bookmarking.value.size)
            songBookmarks.value = new Set(data.songBookmarks || []);
    } catch {
    } finally {
        libraryRefreshing = false;
    }
}
onMounted(() => {
    if (!freeWorkspace.value) libraryTimer = setInterval(refreshLibrary, 5000);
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
        :class="{
            'dark-mode': theme === 'dark',
            'aurora-mode': theme === 'aurora',
        }"
        @scroll.capture="rememberScroll"
    >
        <aside
            v-if="
                reachable === false ||
                saveStatus ||
                liveUncertain ||
                storageStatus === 'failed'
            "
            class="studio-network-status"
            role="status"
            aria-live="polite"
        >
            <strong v-if="reachable === false"
                >Studio cannot reach CuePath.</strong
            >
            <span v-if="reachable === false && storageStatus === 'saved'"
                >Local workspace draft stored on this device.</span
            >
            <span v-if="saveStatus">{{ saveStatus }}</span>
            <span v-if="storageStatus === 'failed'"
                >Browser draft storage failed. Keep this tab open.</span
            >
            <span v-if="liveUncertain"
                >Live command unconfirmed. Check Live before sending
                again.</span
            >
            <button v-if="liveUncertain" class="secondary" @click="confirmLiveChecked">I checked Live</button>
        </aside>
        <Head title="Studio - CuePath" />
        <TeamMembers v-if="teamOpen" @close="teamOpen = false" />
        <input ref="personalPhotoInput" type="file" accept="image/png,image/jpeg,image/webp" hidden
            @change="$event.target.files[0] && updatePersonalPhoto($event.target.files[0])" />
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
                            :aria-label="tab.label"
                            :aria-current="
                                kind === tab.key ? 'page' : undefined
                            "
                            @click="changeKind(tab.key)"
                        >
                            <CuePathGlyph :name="tab.key" :variant="kind === tab.key ? 'solid' : 'outline'" :size="17" />{{ tab.label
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
                    <CuePathGlyph name="transcribe" :variant="kind === 'transcribe' ? 'solid' : 'outline'" :size="16" /><span
                        v-if="transcribeSessionOn"
                        class="capture-badge"
                        :class="{ paused: transcribeStatus === 'paused' }"
                        aria-hidden="true"
                    ></span
                    >Transcribe
                </button>
            </nav>
            <div class="top-actions">
                <ProgrammeStream v-if="liveInputsAllowed" ref="streamControls" />
                <ProjectorLauncher @dismiss="dismissOutputs" :token="token" :user="user">
                    <template #heading-actions><OutputSessionControls :locked="!browserOnline" :audience-closed="audienceClosed" :has-live="Boolean(live?.snapshot || live?.background || live?.ticker || live?.logo_overlay?.enabled)" /></template>
                    <p>Open this link on any screen or paste it into an OBS Browser Source. It includes Stream Audio. Double-click the picture to mute that screen.</p>
                    <div class="panel-actions"><button class="primary" @click="copyLink"><Copy :size="15" />{{ linkReplaced ? 'Copy new programme link' : 'Copy programme link' }}</button></div>
                    <label v-if="manualCopy" class="manual-output-link">Copy the link manually
                        <input ref="manualLink" readonly aria-label="Live output URL" :value="programmeUrl" @focus="$event.target.select()" />
                    </label>
                    <details class="output-details"><summary>Setup details</summary>
                        <p>In OBS, add a Browser source, paste the URL and set it to 1920 × 1080. Keep the default transparent background.</p>
                        <p>Send Live controls what appears here. Anyone with the link can see the output and hear enabled programme audio. Projector Audio is controlled separately.</p>
                    </details>
                    <button v-if="!confirmRotation" class="text-button danger rotate-link" @click="confirmRotation = true"><RefreshCw :size="14" /> Replace programme link</button>
                    <div v-else class="rotation-confirm"><strong>Replace the current link?</strong><p>The old link will stop working. Update every browser source that uses it.</p>
                        <div class="panel-actions"><button class="secondary" :disabled="busy" @click="confirmRotation = false">Cancel</button><button class="secondary danger" :disabled="busy" @click="regenerate">Regenerate link</button></div>
                    </div>
                    <p v-if="noticeArea === 'output' && (notice || error)" role="status">{{ error || notice }}</p>
                    <template #programme><ProgrammeOutputs ref="recorderControls" :key="user.id" :editor-id="user.id" :enabled="localRecordingEnabled" :allowed="liveInputsAllowed" /></template>
                </ProjectorLauncher>
                <StudioPopover v-if="canSelectLogo || !freeWorkspace" label="Studio settings" open-on-hash="#studio-settings" button-class="secondary studio-settings-trigger" align-end heading>
                    <template #trigger><Settings :size="15" aria-hidden="true" /> Studio</template>
                    <div class="settings-tabs" role="group" aria-label="Settings sections">
                        <button v-if="canSelectLogo" :aria-pressed="preferenceSection === 'logo'" @click="preferenceSection = 'logo'">Logo overlay</button>
                        <button v-if="!freeWorkspace" :aria-pressed="preferenceSection === 'brand'" @click="openPreferences('brand')">Brand colours</button>
                        <button v-if="!freeWorkspace" :aria-pressed="preferenceSection === 'transitions'" @click="openPreferences('transitions')">Transitions</button>
                    </div>
                    <fieldset v-if="preferenceSection === 'logo'" class="logo-settings" :disabled="busy">
                        <label>Presentation logo
                            <select :value="branding.logo_id ?? ''" @change="selectWorkspaceLogo(Number($event.target.value) || null)">
                                <option value="">No logo</option>
                                <option v-for="logo in logos" :key="logo.id" :value="logo.id">{{ logo.name }}</option>
                            </select>
                        </label>
                        <button type="button" class="upload-button" @click="fileInput.click()">
                            <Upload :size="16" />Upload a logo
                        </button>
                        <small role="status">{{ overlayDraft ? 'Unapplied changes' : live?.logo_overlay?.enabled ? 'Logo is Live' : 'Logo is off' }}</small>
                        <label class="show-logo">Show logo<input type="checkbox" role="switch" :checked="overlaySettings.enabled" @change="changeOverlay('enabled', $event.target.checked)" /></label>
                        <label>Overlay logo<span class="logo-choice"><img v-if="previewLogo.url" :src="previewLogo.url" alt="" /><select :value="overlaySettings.logo_id || ''" @change="changeOverlay('logo_id', Number($event.target.value) || null)"><option value="">Choose a logo</option><option v-for="logo in logos" :key="logo.id" :value="logo.id">{{ logo.name }}</option></select></span></label>
                        <fieldset class="corner-picker">
                            <legend>Position</legend>
                            <div>
                                <button v-for="corner in ['top-left','top-right','bottom-left','bottom-right']"
                                    :key="corner" type="button" class="secondary"
                                    :aria-label="corner.replace('-', ' ')" :title="corner.replace('-', ' ')"
                                    :aria-pressed="overlaySettings.corner === corner" @click="changeOverlay('corner', corner)">
                                    <svg viewBox="0 0 24 18" width="24" height="18" aria-hidden="true">
                                        <rect x="1" y="1" width="22" height="16" rx="2" fill="none" stroke="currentColor" stroke-width="1.5" />
                                        <rect :x="corner.endsWith('left') ? 4 : 13" :y="corner.startsWith('top') ? 4 : 9"
                                            width="7" height="5" rx="1" fill="currentColor" />
                                    </svg>
                                </button>
                            </div>
                        </fieldset>
                        <label class="ticker-clear"><input type="checkbox" :checked="overlaySettings.avoid_ticker" @change="changeOverlay('avoid_ticker', $event.target.checked)" /> Keep clear of ticker</label>
                        <div class="panel-actions settings-footer"><button class="secondary" :disabled="!overlayDraft" @click="overlayDraft = null">Discard changes</button><button class="primary" :disabled="!overlayDraft || (overlaySettings.enabled && !previewLogo.url)" @click="sendOverlay">Apply logo to Live</button></div>
                    </fieldset>
                <form v-else @submit.prevent="savePreferences">
                    <template v-if="preferenceSection === 'brand'">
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
                    </template>
                    <template v-else>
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
                    </template>
                    <p v-if="preferenceSection === 'brand'" class="muted field-help">
                        Brand colours apply to new items. Saved items and live
                        graphics keep their existing colours.
                    </p>
                    <button class="primary" :disabled="busy">
                        {{ preferenceSection === "brand" ? "Save brand defaults" : "Save transition settings" }} <Check :size="16" />
                    </button>
                </form>
                    <p v-if="noticeArea === 'settings' && (notice || error)" role="status">{{ error || notice }}</p>
                </StudioPopover>
                <span class="top-profile-divider" aria-hidden="true"></span>
                <details
                    ref="profileMenu"
                    class="profile-menu"
                    @toggle="profileToggled($event, 'header')"
                    @keydown.esc.stop.prevent="closeProfileMenu('header')"
                >
                    <summary aria-label="Profile menu" title="Profile menu">
                        <span class="user-avatar">
                            <img v-if="avatarUrl && avatarUrl !== failedAvatar" :key="avatarUrl" :src="avatarUrl" class="workspace-avatar-image" referrerpolicy="no-referrer" alt="" @error="failedAvatar = $event.target.getAttribute('src')" />
                            <template v-else>{{ userInitials }}</template>
                        </span>
                    </summary>
                    <div class="profile-dropdown">
                        <ThemePicker
                            :model-value="theme"
                            @update:model-value="selectTheme"
                        />
                        <strong>{{ user?.name }}</strong>
                        <button :disabled="photoBusy" @click="personalPhotoInput.click()">Change profile photo</button>
                        <button v-if="hasUploadedPhoto" :disabled="photoBusy" @click="updatePersonalPhoto(null)">Remove uploaded photo</button>
                        <p v-if="photoError" role="alert">{{ photoError }}</p>
                        <button
                            v-if="user?.is_owner && !freeWorkspace"
                            @click="
                                plan?.features?.team
                                    ? (teamOpen = true)
                                    : router.visit('/billing');
                                profileMenu.open = false;
                            "
                        >
                            <Users :size="16" />Team members
                        </button>
                        <button
                            v-if="!freeWorkspace"
                            @click="router.visit('/companion')"
                        >
                            CuePath Remote
                        </button>
                        <button
                            v-if="$page.props.adminUrl"
                            @click="router.visit($page.props.adminUrl)"
                        >
                            <Users :size="16" />Platform administration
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
                    <CuePathGlyph :name="tab.key" :variant="kind === tab.key ? 'solid' : 'outline'" :size="17" /><span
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
                <button v-if="!freeWorkspace" type="button" aria-label="Open Remote" title="Open Remote" @click="router.visit('/companion')">
                    <Smartphone :size="18" aria-hidden="true" />
                    <span class="rail-label">Companion</span>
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
                        <span class="rail-avatar">
                            <img v-if="avatarUrl && avatarUrl !== failedAvatar" :key="avatarUrl" :src="avatarUrl" class="workspace-avatar-image" referrerpolicy="no-referrer" alt="" @error="failedAvatar = $event.target.getAttribute('src')" />
                            <template v-else>{{ userInitials }}</template>
                        </span>
                    </summary>
                    <div class="profile-dropdown">
                        <ThemePicker
                            :model-value="theme"
                            @update:model-value="selectTheme"
                        />
                        <strong>{{ user?.name }}</strong>
                        <button :disabled="photoBusy" @click="personalPhotoInput.click()">Change profile photo</button>
                        <button v-if="hasUploadedPhoto" :disabled="photoBusy" @click="updatePersonalPhoto(null)">Remove uploaded photo</button>
                        <p v-if="photoError" role="alert">{{ photoError }}</p>
                        <button
                            v-if="user?.is_owner && !freeWorkspace"
                            @click="
                                plan?.features?.team
                                    ? (teamOpen = true)
                                    : router.visit('/billing');
                                railProfileMenu.open = false;
                            "
                        >
                            <Users :size="16" />Team members
                        </button>
                        <button
                            v-if="!freeWorkspace"
                            @click="router.visit('/companion')"
                        >
                            CuePath Remote
                        </button>
                        <button
                            v-if="$page.props.adminUrl"
                            @click="router.visit($page.props.adminUrl)"
                        >
                            <Users :size="16" />Platform administration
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

        <PaidFeaturePreview v-if="featureLocked" :kind="kind" :plan="plan" :lost-camera-access="lostCameraAccess" />
        <section v-else class="workspace">
            <TickerWorkspace
                v-if="!freeWorkspace && tickerMounted"
                v-show="kind === 'ticker'"
                ref="tickerWorkspace"
                :active="kind === 'ticker'"
                :live="live"
                :clock-offset="clockOffset"
                :busy="busy"
                :initial-group="requestedKind === 'ticker' ? landing.group : undefined"
                :memory="workspace.ticker"
                @preview="tickerPreview = $event"
                @select="previewTickerCleared = false"
                @ready="tickerReady = $event"
                @live="mediaChanged"
            />
            <LiveInputsWorkspace
                v-if="!freeWorkspace && liveInputsAllowed && liveInputsMounted"
                :active="kind === 'live_input'"
                ref="liveInputsWorkspace"
                :programme-buffer="programmeBuffer"
                :live="live"
                @preview="liveInputPreview"
                @ready="mediaReady.live_input = $event"
                @live="mediaChanged"
            />
            <MediaWorkspace
                v-if="!freeWorkspace && videoMounted"
                v-show="kind === 'video'"
                ref="videoWorkspace"
                kind="video"
                :active="kind === 'video'"
                :live="live"
                :busy="busy"
                :clock-offset="clockOffset"
                :landing="requestedKind === 'video' ? landing : undefined"
                :memory="workspace.media.video"
                :player-progress="previewProgress"
                @handover="audibleMonitor === 'preview' && (audibleMonitor = '')"
                :preview-fit="previewBackgroundFit"
                @preview="mediaPreviews.video = $event"
                @ready="mediaReady.video = $event"
                @live="mediaChanged"
                @send="publish"
            />
            <MediaWorkspace
                v-if="!freeWorkspace && filesMounted"
                v-show="kind === 'file'"
                ref="filesWorkspace"
                kind="file"
                :active="kind === 'file'"
                :live="live"
                :busy="busy"
                :clock-offset="clockOffset"
                :landing="requestedKind === 'file' ? landing : undefined"
                :memory="workspace.media.file"
                :preview-fit="previewBackgroundFit"
                @preview="mediaPreviews.file = $event"
                @ready="mediaReady.file = $event"
                @live="mediaChanged"
                @send="publish"
            />
            <TranscribeWorkspace
                @select-logo="selectWorkspaceLogo"
                v-if="!freeWorkspace && transcribeMounted"
                v-show="kind === 'transcribe'"
                :main-input="
                    studioAudio.state.mainStatus === 'ready'
                        ? studioAudio.borrowMain
                        : null
                "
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
                :prepared-editions="preparedBibleEditions"
                :landing="requestedKind === 'bible' ? landing : undefined"
                @worship-background="saveWorshipBackground($event, 'bible')"
                @select-logo="selectWorkspaceLogo"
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
                        'live_input',
                        'file',
                        'ticker',
                    ].includes(kind)
                "
                class="library panel"
                :class="{
                    'song-editor-open': libraryView === 'editor',
                }"
            >
                <OpenInCompanion :library="kind" :context="{ item: draft.id, index: kind === 'song' ? selectedSection : selectedEntry }" />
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
                        aria-label="Create"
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
                        Create<span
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
                    :commit="libraryContentSaved"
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
                    :commit="libraryContentSaved"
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
                                ><CuePathGlyph
                                    :name="activeTab.key"
                                    :variant="draft.id === item.id ? 'solid' : 'outline'"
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
                        <CuePathGlyph :name="activeTab.key" variant="solid" :size="28" />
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
                        'live_input',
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
                <ProductionControls />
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
                        @select-logo="selectWorkspaceLogo"
                        :layout-controls="false"
                        :shared-background="kind === 'song'"
                        @worship-background="saveWorshipBackground($event, 'song')"
                        :model-value="kind === 'song' && branding.worship_background ? { ...draft.config, background: branding.worship_background } : draft.config"
                        @update:model-value="updateAppearance"
                        :logos="logos"
                        :branding="branding"
                        :show-logo="kind === 'lower_third'"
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
                        <button v-if="kind === 'lower_third'" class="text-button" @click="fileInput.click()">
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
                            <button v-if="previewCamera?.stream" type="button" class="preview-layer-toggle"
                                :disabled="!canMonitorPreview" :aria-pressed="audibleMonitor === 'preview'"
                                :title="`Monitor ${previewCamera.name} on this computer`"
                                @click="audibleMonitor = audibleMonitor === 'preview' ? '' : 'preview'">
                                {{ audibleMonitor === 'preview' ? 'Stop listening' : 'Listen in Preview' }}
                            </button>
                            <button v-if="livePreviewSession" type="button" class="preview-layer-toggle"
                                :aria-pressed="previewMotion" @click="previewMotion = !previewMotion">
                                Preview motion
                            </button>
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
                                {{ sendingVideo ? "Sending Live…" : "Send Live" }}
                            </button>
                        </div>
                    </div>
                    <div class="preview-composition-controls">

                        <div class="preview-toolbar">
                        <div class="preview-composition-row">
                            <label
                                class="preview-fit-control"
                                title="Fit shows the entire image. Fill covers the screen and may crop its edges."
                                ><select
                                    aria-label="Preview media fit"
                                    :value="previewBackground?.fit || 'contain'"
                                    :disabled="busy || !previewBackground"
                                    @change="setPreviewFit"
                                >
                                    <option value="contain">Fit</option>
                                    <option value="cover">Fill</option>
                                </select>
                            </label>

                            <ScreenFormats
                                compact
                                :model-value="
                                    preview?.layout ||
                                    contentPreview?.layout ||
                                    'full'
                                "
                                :disabled="
                                    busy ||
                                    !contentPreview ||
                                    contentPreview.kind === 'lower_third'
                                "
                                @update:model-value="setPreviewLayout"
                            />
                        </div>
                        <div
                            class="preview-composition-row preview-layer-toggles"
                            role="group"
                            aria-label="Preview layers"
                        >
                            <button
                                type="button"
                                class="preview-layer-toggle"
                                aria-label="Use as background"
                                :aria-pressed="previewBackgroundEnabled"
                                :disabled="busy || !previewBackgroundAvailable"
                                :title="
                                    mediaActive
                                        ? previewBackgroundEnabled
                                            ? 'Clear Preview background'
                                            : 'Use the previewed media as background'
                                        : previewBackgroundEnabled
                                          ? 'Hide Preview background'
                                          : 'Show Preview background'
                                "
                                @click="togglePreviewBackground"
                            >
                                <CuePathGlyph name="background" :variant="previewBackgroundEnabled ? 'solid' : 'outline'" :size="16" /><span class="layer-label">BG</span>
                            </button>
                            <button
                                type="button"
                                class="preview-layer-toggle"
                                aria-label="Text visibility"
                                :aria-pressed="
                                    !!contentPreview && !previewTextCleared
                                "
                                :disabled="busy || !contentPreview"
                                :title="
                                    previewTextCleared
                                        ? 'Show text in Preview'
                                        : 'Hide text in Preview'
                                "
                                @click="
                                    previewTextCleared = !previewTextCleared
                                "
                            >
                                <CuePathGlyph name="text" :variant="contentPreview && !previewTextCleared ? 'solid' : 'outline'" :size="16" /><span class="layer-label">Text</span>
                            </button>
                            <button
                                type="button"
                                class="preview-layer-toggle"
                                aria-label="Ticker visibility"
                                :aria-pressed="!!previewTicker"
                                :disabled="busy || !previewTickerAvailable"
                                :title="
                                    !previewTickerAvailable
                                        ? 'No ticker available in Preview'
                                        : previewTickerCleared
                                          ? 'Show ticker in Preview'
                                          : 'Hide ticker in Preview'
                                "
                                @click="
                                    previewTickerCleared = !previewTickerCleared
                                "
                            >
                                <CuePathGlyph name="ticker" :variant="previewTicker ? 'solid' : 'outline'" :size="16" /><span class="layer-label">Ticker</span>
                            </button>
                            <button
                                type="button"
                                class="preview-layer-toggle preview-transparent-button"
                                aria-label="Transparent text background"
                                :aria-pressed="!!preview?.transparent"
                                :disabled="
                                    busy ||
                                    !contentPreview ||
                                    previewTextCleared
                                "
                                :title="
                                    preview?.transparent
                                        ? 'Text background: transparent'
                                        : 'Text background: solid'
                                "
                                @click="
                                    setPreviewTransparent({
                                        target: {
                                            checked: !preview?.transparent,
                                        },
                                    })
                                "
                            >
                                <CuePathGlyph name="transparency" :variant="preview?.transparent ? 'solid' : 'outline'" :size="16" /><span class="layer-label">Transparent</span>
                            </button>

                        </div>
                        </div>
                    </div>
                    <GraphicStage
                        local-monitor
                        :monitor-photo="avatarUrl !== failedAvatar ? avatarUrl : null"
                        :monitor-initials="userInitials"
                        @photo-error="failedAvatar = $event"
                        :snapshot="preview"
                        :local-input="previewCamera"
                        @input-status="liveInputsWorkspace?.status($event)"
                        :quiet="audibleMonitor !== 'preview' || !!previewCamera?.stream"
                        :logo-overlay="previewLogo"
                        :ticker="previewTicker"
                        :output-token="token"
                        :background="previewBackground"
                        @media-progress="previewProgress = $event"
                        :local-transport="kind === 'video' && selectedPreviewMedia?.id === previewBackground?.id"
                        @media-metadata="
                            mediaActive &&
                            (kind === 'video'
                                ? videoWorkspace
                                : filesWorkspace
                            )?.rememberMetadata($event)
                        "
                        :clock-offset="mediaActive ? 0 : clockOffset"
                        :revision="'preview'"
                        checker
                        fit
                    >
                        <template v-if="showVideoStill" #backdrop>
                            <LiveVideoStill v-if="!previewBackground.hidden" :key="livePreviewSession"
                                :stage="liveStage?.$el" :background="live.background" :fit="previewBackground.fit"
                                :position="liveProgress?.session === livePreviewSession ? liveProgress.time : mediaPosition(live.background, Date.now() + clockOffset)" />
                        </template>
                    </GraphicStage>
                    <audio v-if="previewCamera?.stream && canMonitorPreview && audibleMonitor === 'preview'"
                        :key="previewCamera.id" :srcObject.prop="previewCamera.stream" autoplay
                        @error="studioAudio.error.value = 'Could not play the selected camera audio on this computer.'" />
                            <MonitorPlaybackControls
                                v-if="
                                    mediaActive &&
                                    kind === 'video' && !showVideoStill &&
                                    previewBackground?.kind === 'video'
                                "
                                :key="previewBackground.id"
                                :progress="previewProgress?.id === previewBackground.id ? previewProgress : null"
                                label="Preview"
                                :background="previewBackground"

                                :busy="busy"
                                local-preview
                                @play="videoWorkspace?.togglePreview($event)"
                                @seek="videoWorkspace?.previewSeek($event)"

                            />

                    <div class="preview-caption">
                        <span>{{ activeTab.description }}</span><span
                            >1920 × 1080</span
                        >
                    </div>
                </div>
                <div class="monitor live-monitor panel">
                    <div class="monitor-heading live-controls">
                        <h2>
                            <span
                                class="live-dot"
                                :class="{
                                    on:
                                        live?.snapshot ||
                                        live?.background ||
                                        live?.ticker || live?.logo_overlay?.enabled,
                                }"
                            ></span
                            >Live
                        </h2>
                        <div
                            class="monitor-header-actions live-control-actions"
                            :class="{ 'ticker-actions': !!live?.ticker }"
                        >
                            <span class="monitor-kind">{{ liveKind }}</span>
                            <span
                                class="live-label"
                                :class="{
                                    on:
                                        live?.snapshot ||
                                        live?.background ||
                                        live?.ticker || live?.logo_overlay?.enabled,
                                }"
                                >{{
                                    live?.snapshot ||
                                    live?.background ||
                                    live?.ticker || live?.logo_overlay?.enabled
                                        ? "ON AIR"
                                        : "CLEAR"
                                }}</span
                            >
                            <label
                                class="preview-transparent-toggle"
                                title="Hide the background on Live now"
                                ><input
                                    type="checkbox"
                                    aria-label="Hide live background"
                                    :checked="!!live?.background?.hidden"
                                    :disabled="busy || !live?.background"
                                    @change="toggleBackgroundHidden"
                                />Hide BG</label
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
                                v-if="live?.background || sendingVideo"
                                class="clear-button"
                                :disabled="stoppingVideo"
                                @click="stopBackground"
                            >
                                <Square :size="13" />{{ stoppingVideo ? "Stopping…" : "Stop BG" }}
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
                        local-monitor
                        :monitor-photo="avatarUrl !== failedAvatar ? avatarUrl : null"
                        :monitor-initials="userInitials"
                        @photo-error="failedAvatar = $event"
                        ref="liveStage"
                        :receive-main="false"
                        :audio="live?.audio"
                        @media-playback="studioAudio.observe"
                        @media-progress="liveProgress = $event"
                        :output-token="token"
                        :snapshot="live?.snapshot"
                        :quiet="audibleMonitor !== 'live'"
                        :logo-overlay="live?.logo_overlay"
                        :ticker="live?.ticker"
                        :background="live?.background"
                        :prepared="live?.prepared_media"
                        :clock-offset="clockOffset"
                        :revision="live?.revision"
                        :fade="live?.fade_ms ?? 300"
                        :reduced="live?.reduced_motion"
                        checker
                        fit
                    >
                    </GraphicStage>
                            <MonitorPlaybackControls
                                v-if="live?.background?.kind === 'video'"
                                :key="live.background.playback_id"
                                :progress="liveProgress?.session === live.background.playback_id ? liveProgress : null"
                                label="Live"
                                :background="live.background"
                                :clock-offset="clockOffset"


                                :busy="busy"
                                @play="
                                    controlLiveVideo($event ? 'play' : 'pause')
                                "
                                @seek="
                                    controlLiveVideo('seek', {
                                        position: $event,
                                    })
                                "

                            />

                </div>
                <StudioAudioPanel
                    :operator-id="user.id"
                    :key="user.id"
                    v-if="!freeWorkspace"
                    :audio="live?.audio"
                    :controller="studioAudio"
                    :listen="audibleMonitor"
                    :title="live?.background?.title"
                    :live-input-playback="live?.background?.kind === 'live_input' ? live.background.playback_id : undefined"
                    :source-muted="live?.background?.kind === 'live_input' && !!live.background.source_audio_muted"
                    :preview-available="canMonitorPreview"
                    :preview-title="previewBackground?.title"
                    :transport-available="audioTransportAvailable"
                    :open="audioSetupOpen"
                    @open="audioSetupOpen = $event"
                    @listen="audibleMonitor = $event"
                />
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

<style scoped>
.preview-bg-pin {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 6px 12px;
    background: var(--ui-inset);
    color: var(--ui-ink);
    border-bottom: 1px solid var(--ui-divider);
    font-size: 11px;
}
.preview-bg-pin span {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.preview-bg-pin button {
    flex-shrink: 0;
}
</style>

<style scoped>
.settings-sections { display: grid; gap: 8px; margin-top: 10px; }
.overlay-controls {
    display: grid;
    gap: 10px;
    min-inline-size: 0;
    margin: 0;
    border: 0;
    padding: 0;
    text-align: start;
}
.overlay-controls legend {
    box-sizing: border-box;
    width: 100%;
    margin-bottom: 6px;
    padding: 0 0 10px;
    border-bottom: 1px solid var(--ui-divider);
    font-weight: 700;
}
.overlay-status {
    float: inline-end;
    color: var(--ui-muted);
    font-weight: 500;
}
.overlay-controls label {
    display: grid;
    align-items: center;
    gap: 10px;
    min-width: 0;
    margin: 0;
    font-size: 13px;
}
.overlay-field { grid-template-columns: 56px minmax(0, 1fr); }
.overlay-field select {
    width: 100%;
    min-width: 0;
    margin: 0;
    text-overflow: ellipsis;
}
.overlay-check {
    grid-template-columns: 1fr auto;
    min-height: 32px;
    cursor: pointer;
}
.overlay-check input { width: 16px; height: 16px; margin: 0; }
.overlay-footer {
    display: flex;
    justify-content: flex-end;
    padding-top: 10px;
    border-top: 1px solid var(--ui-divider);
}
.preview-composition-controls {
    padding: 8px 14px;
    background: var(--ui-inset);
    border-bottom: 1px solid var(--ui-divider);
    display: grid;
    gap: 8px;
    flex-shrink: 0;
}
.preview-composition-row {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
</style>

<style scoped>
.preview-fit-control {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 11px;
    color: var(--ui-ink);
}
.preview-fit-control select {
    width: auto;
    min-height: 32px;
    margin: 0;
    padding: 4px 20px 4px 7px;
    font-size: 11px;
}
</style>

<style scoped>
.preview-composition-controls {
    gap: 6px;
    padding: 7px 12px;
}
.preview-composition-row {
    gap: 6px;
    flex-wrap: nowrap;
}
.preview-layer-toggle {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    min-width: 48px;
    height: 30px;
    padding: 4px 8px;
    border: 1px solid var(--ui-border);
    border-radius: 5px;
    background: var(--ui-panel);
    color: var(--ui-ink);
    font-size: 11px;
    white-space: nowrap;
}
.preview-layer-toggle[aria-pressed="true"] {
    background: var(--ui-selected);
    border-color: var(--ui-focus);
    font-weight: 600;
}
.preview-layer-toggle[aria-pressed="false"]:not(:disabled) {
    color: var(--ui-muted);
}
.preview-layer-toggle:disabled {
    opacity: 0.4;
    cursor: not-allowed;
}
.preview-layer-toggle:focus-visible {
    outline: 2px solid var(--ui-focus);
    outline-offset: 2px;
}
</style>

<style scoped>
.studio-app.studio-app .workspace .live-monitor {
    display: grid;
    grid-template-columns: 90px minmax(0, 1fr);
    align-items: stretch;
    overflow: hidden;
}
.studio-app.studio-app .workspace .live-controls {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    justify-content: flex-start;
    gap: 7px;
    padding: 9px 7px;
    min-height: 0;
    border-bottom: 0;
    border-right: 1px solid var(--ui-divider);
    overflow-y: auto;
    flex-wrap: nowrap;
}
.studio-app.studio-app .live-controls h2 {
    font-size: 11px;
    margin: 0;
}
.studio-app.studio-app .live-control-actions {
    flex-shrink: 0;
    flex-wrap: nowrap;
    display: flex;
    flex-direction: column;
    align-items: stretch;
    justify-content: flex-start;
    gap: 5px;
    width: 100%;
    min-width: 0;
}
.studio-app.studio-app .live-control-actions .monitor-kind {
    font-size: 9px;
    text-align: left;
}
.studio-app.studio-app .live-control-actions .live-label {
    align-self: flex-start;
    font-size: 8px;
}
.studio-app.studio-app .live-control-actions .clear-button {
    width: 100%;
    min-height: 25px;
    padding: 4px;
    justify-content: flex-start;
    gap: 4px;
    font-size: 9px;
    white-space: nowrap;
}
.studio-app.studio-app .live-control-actions .preview-transparent-toggle {
    font-size: 9px;
    gap: 4px;
    min-height: 24px;
}
.studio-app.studio-app .workspace .live-monitor .graphic-stage {
    margin: 0;
    width: 100%;
    height: 100%;
    min-width: 0;
    min-height: 0;
    aspect-ratio: auto;
    border: 0;
}
@media (max-width: 900px) {
    .studio-app.studio-app .workspace .live-monitor {
        min-height: 210px;
    }
}
</style>

<style scoped>
.preview-composition-controls { container-type: inline-size; }
.preview-toolbar {
    display: flex;
    align-items: center;
    flex-wrap: nowrap;
    gap: 4px;
}
.preview-toolbar .preview-composition-row,
.preview-toolbar :deep(.layout-options) {
    gap: 3px;
}
.preview-toolbar :deep(.compact .layout-options button) {
    width: 31px;
}
.preview-toolbar .preview-layer-toggle {
    min-width: 0;
    padding-inline: 5px;
    gap: 3px;
}
/* Retain a shape cue when compact controls show only icons. */
.preview-toolbar :deep(button[aria-pressed="true"]:enabled) {
    position: relative;
}
.preview-toolbar :deep(button[aria-pressed="true"]:enabled)::after {
    content: "";
    position: absolute;
    inset-inline: 0;
    bottom: 2px;
    width: 10px;
    height: 2px;
    margin-inline: auto;
    border-radius: 2px;
    background: currentColor;
}
.preview-layer-toggles { flex-wrap: nowrap; }
@container (max-width: 460px) {
    .preview-toolbar .layer-label { display: none; }
    .preview-toolbar .preview-layer-toggle { width: 32px; }
}
@container (max-width: 335px) {
    .preview-toolbar .preview-layer-toggle,
    .preview-toolbar :deep(.compact .layout-options button) { width: 25px; }
    .preview-toolbar .preview-fit-control select { padding-inline: 3px; }
}
.studio-app .monitor:not(.live-monitor) > .monitor-heading {
    min-height: 36px;
    padding: 2px 12px;
}
@media (min-width: 961px) {
    .studio-app .workspace .monitor-column {
        grid-template-rows: minmax(0, 1.8fr) minmax(max-content, 0.8fr) auto auto;
        overflow: visible;
    }
    .studio-app .workspace .monitor:not(.live-monitor) > .graphic-stage {
        flex: 1 1 0;
        min-height: 0;
        width: calc(100% - 16px);
        aspect-ratio: auto;
        margin: 4px 8px 0;
    }
    .studio-app.studio-app .workspace .live-monitor {
        grid-template-columns: 146px minmax(0, 1fr);
        grid-template-rows: minmax(0, 1fr);
    }
    .studio-app.studio-app .workspace .live-controls {
        overflow: visible;
        padding: 6px;
        gap: 4px;
    }
    .studio-app.studio-app .live-control-actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 4px;
        align-items: center;
    }
}
@media (pointer: coarse) {
    .preview-toolbar button,
    .preview-toolbar :deep(.layout-options button) {
        min-height: 44px;
        min-width: 44px;
    }
}
</style>

<style scoped>
.studio-network-status {
    position: fixed;
    z-index: 100;
    bottom: 16px;
    left: 50%;
    transform: translateX(-50%);
    max-width: min(600px, 95vw);
    background: var(--ui-surface);
    color: var(--ui-ink);
    border: 2px solid var(--ui-danger);
    padding: 8px 16px;
    display: grid;
    gap: 3px;
    border-radius: 6px;
}
</style>

<style scoped>
.live-monitor > .monitor-player { grid-column: 1 / -1; }
@media (max-width: 620px) {
    .studio-app.studio-app > .topbar {
        height: auto;
        flex-wrap: wrap;
        gap: 4px;
    }
    .studio-app.studio-app .top-actions {
        gap: 4px;
        margin-left: auto;
    }
    .studio-app.studio-app .top-profile-divider { display: none; }
}
</style>

<style scoped>
.settings-tabs,.panel-actions,.logo-choice,.show-logo,.ticker-clear {display:flex;align-items:center;gap:8px;}
.settings-tabs {border-bottom:1px solid var(--ui-border);margin-bottom:12px;}
.settings-tabs button {background:transparent;color:inherit;border:0;padding:8px;border-bottom:3px solid transparent;}
.settings-tabs button[aria-pressed=true] {border-bottom-color:#a6bc12;font-weight:700;}
.logo-settings,.corner-picker {border:0;min-width:0;padding:0;margin:0;}
.logo-settings,.output-details[open],.settings-tabs ~ form {display:grid;gap:12px;}
.logo-settings label:not(.show-logo):not(.ticker-clear),.settings-tabs ~ form label:not(.checkbox-label),.manual-output-link {display:grid;gap:5px;}
.show-logo {justify-content:space-between;font-weight:600;}
.logo-choice img {width:32px;height:32px;object-fit:contain;}
.logo-choice select {flex:1;min-width:0;}
.corner-picker legend {margin-bottom:5px;}
.corner-picker div {display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:6px;}
.corner-picker button {min-width:0;min-height:40px;justify-content:center;}
.corner-picker button[aria-pressed=true] {background:var(--ui-selected);box-shadow:inset 0 0 0 2px currentColor;}
.settings-footer,.rotation-confirm {border-top:1px solid var(--ui-border);padding-top:10px;}
.panel-actions {flex-wrap:wrap;}
.rotate-link {justify-self:start;min-height:32px;font-size:12px;}
.show-logo input[role=switch] {appearance:none;width:36px;height:20px;flex:none;border-radius:20px;cursor:pointer;border:1px solid var(--ui-border);background:var(--ui-inset);position:relative;}
.show-logo input[role=switch]::after {content:"";display:block;position:absolute;left:2px;top:2px;background:var(--ui-muted);border-radius:50%;width:14px;height:14px;}
.show-logo input[role=switch]:checked {background:#14285d;}
.show-logo input[role=switch]:checked::after {left:18px;background:white;}
.settings-footer {justify-content:flex-end;}

.output-details summary {cursor:pointer;}
.output-details p,.rotation-confirm p {font-size:13px;margin:6px 0;}
</style>

<style scoped>
.studio-tv-output p { font-size: 13px; margin: 0; }
.studio-tv-output :deep(.tv-controls button) { padding: 6px 10px; border: 1px solid var(--ui-border); border-radius: 5px; background: var(--ui-panel); color: var(--ui-ink); }
.workspace-avatar-image {
    width: 100%;
    height: 100%;
    min-width: 0;
    min-height: 0;
    box-sizing: border-box;
    object-fit: contain;
    border-radius: inherit;
    padding: 3px;
    background: white;
}
.rail-avatar .workspace-avatar-image {
    display: block;
    object-fit: cover;
    padding: 0;
}
</style>
