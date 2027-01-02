<script setup>
import RemoteCuePreview from "../Components/RemoteCuePreview.vue";
import RemoteTickerControls from "../Components/RemoteTickerControls.vue";
import RemoteAssetPreview from "../Components/RemoteAssetPreview.vue";
import RemoteAssetUpload from "../Components/RemoteAssetUpload.vue";
import ContentLibraryEditor from "../Components/ContentLibraryEditor.vue";
import { tickerPlaybackFields } from "../lib/ticker";
import CompanionBible from "../Components/CompanionBible.vue";
import CompanionSlideStrip from "../Components/CompanionSlideStrip.vue";
import ProjectorLauncher from "../Components/ProjectorLauncher.vue";
import CompanionStudioSettings from "../Components/CompanionStudioSettings.vue";
import CompanionCopyLink from "../Components/CompanionCopyLink.vue";
import CompanionTv from "../Components/CompanionTv.vue";
import CuePathGlyph from "../Components/CuePathGlyph.vue";
import { ref, computed, onMounted, onBeforeUnmount, nextTick } from "vue";
import { Head } from "@inertiajs/vue3";
import {
    ArrowLeft,
    ArrowRight,
    Send,
    RefreshCw,
} from "lucide-vue-next";
import BrandLogo from "../Components/BrandLogo.vue";
import GraphicStage from "../Components/GraphicStage.vue";
import { api } from "../lib/api";
defineProps({ tvUrl: String, castReceiverId: String });
const data = ref(null),
    error = ref(""),
    syncError = ref(""),
    message = ref(""),
    busy = ref(false),
    tab = ref("control");
const liveHeading = ref(null);
const companionTheme = ref("dark");
onMounted(() => {
    try {
        const saved = localStorage.getItem("cuepath.companion.theme");
        if (["light", "aurora"].includes(saved)) companionTheme.value = saved;
    } catch {}
});
function chooseTheme(value) {
    companionTheme.value = value;
    try { localStorage.setItem("cuepath.companion.theme", value); } catch {}
}
const studioSettings = ref(null);
const projectorLauncher = ref(null);
const phone = ref(false);
onMounted(() => {
    phone.value = navigator.userAgentData?.mobile ??
        /iPhone|iPod|Android.*Mobile|Windows Phone/i.test(navigator.userAgent);
});
const landing = new URLSearchParams(location.search);
const libraryCategory = landing.get("library");
let landingPending = landing.has("library");
if (landingPending) tab.value = "library";
const selectedGroupId = ref("");
const categories = ["song", "excerpt", "lower_third", "bible", "ticker", "media", "documents"];
const category = ref(categories.includes(libraryCategory) ? libraryCategory : "song"),
    query = ref(""),
    selection = ref(null),
    selectionIndex = ref(0);
const tickerEditor = ref(null);
const tickerMemory = ref({});
const tickerSession = ref({ saving: false });
const tickerGroups = computed(() => data.value?.ticker_groups || []);
const selectedTicker = computed(() => tickerGroups.value.find(group => group.id === selectedGroupId.value));
const matchingTickers = computed(() => {
    const search = query.value.trim().toLowerCase();
    return tickerGroups.value.filter(group =>
        group.name.toLowerCase().includes(search) ||
        group.messages.some(message => message.body.toLowerCase().includes(search)),
    );
});
const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");
function tickerSaved(group) {
    data.value.ticker_groups = [group, ...tickerGroups.value.filter(item => item.id !== group.id)];
    tickerMemory.value = {};
    selectedGroupId.value = group.id;
    message.value = "Ticker group saved.";
}
function tickerRemoved(id) {
    data.value.ticker_groups = tickerGroups.value.filter(group => group.id !== id);
}
function sendTicker(group, message) {
    if (group?.messages.length) return command("ticker", {
        group_id: group.id, group_revision: group.revision, ...tickerPlaybackFields(group, message),
    });
}
const now = ref(Date.now()),
    lastSync = ref(0),
    online = ref(navigator.onLine),
    selectionCard = ref(null);
let timer,
    pendingSync = null,
    stopped = false,
    librarySyncedAt = 0,
    mutationVersion = 0;
const outputChanged = ref(false);
const stale = computed(
    () => !online.value || !!syncError.value || !data.value || now.value - lastSync.value > 8000,
);
const outputLabel = computed(() => (data.value?.paired ? "Paired" : "Your output") + " · " + (data.value?.target_name || "…"));
const connectionLabel = computed(() => stale.value ? (data.value ? "Connection lost. Live controls paused." : "Connecting…") : "Connected");
const locked = computed(() => busy.value || stale.value || outputChanged.value);
const cursor = computed(() =>
    data.value?.cursor &&
    data.value.cursor.revision === data.value?.live?.revision
        ? data.value.cursor
        : null,
);
const assetCategories = {
    media: ["image", "video", "slideshow"],
    documents: ["pdf", "slides", "docx", "presentation"],
};
const assetCategory = computed(() => assetCategories[category.value]);
const groups = computed(() => {
    if (!assetCategory.value) return [];
    const byGroup = new Map((data.value?.groups || [])
        .filter(group => category.value === "documents" ? group.kind === "file" : assetCategory.value.includes(group.kind))
        .map(group => [group.id, { ...group, items: [] }]));
    for (const asset of data.value?.assets || []) {
        const group = byGroup.get(asset.group_id);
        if (group && (group.kind === asset.kind || (group.kind === "file" && assetCategory.value.includes(asset.kind))))
            group.items.push(asset);
    }
    return [...byGroup.values()];
});
const selectedGroup = computed(() => groups.value.find(group => group.id === selectedGroupId.value));
const bibleLocation = ref(null);
const studioHref = computed(() => {
    if (tab.value !== "library" && !cursor.value && !selection.value && !selectedGroupId.value && !bibleLocation.value) return "/";
    let section = category.value;
    let item = selection.value;
    let group = selectedGroupId.value;
    let index = selectionIndex.value;
    const live = tab.value === "control" ? cursor.value : null;
    if (live?.type === "item") {
        item = data.value.items?.find(entry => entry.id === live.id);
        section = item?.kind ?? data.value.live.snapshot?.kind;
        index = live.index;
        group = null;
    } else if (live?.type === "media") {
        const id = live.image_ids?.[live.index] ?? live.id;
        item = data.value.assets?.find(entry => entry.id === id);
        section = assetCategories.documents.includes(item?.kind) ? "documents" : "media";
        group = item?.group_id;
        index = live.image_ids ? 0 : live.index;
    }
    const params = new URLSearchParams({ from: "companion", section: ({ documents: "file", media: "video" })[section] ?? section });
    if (group) params.set("group", group);
    if (item) {
        params.set("item", item.id);
        params.set("index", index);
    }
    if (section === "bible" && bibleLocation.value) {
        for (const [key, value] of Object.entries(bibleLocation.value)) params.set(key, value);
    }
    return "/?" + params;
});
const remoteUpload = ref(null), assetPreviewDialog = ref(null);
const uploadKind = computed(() => category.value === "documents" ? "file" : category.value === "media" ? "image" : null);
const uploadAllowed = computed(() => uploadKind.value === "file" ? data.value?.can_upload_pdf : uploadKind.value === "image" && data.value?.can_upload_image);
const uploadDestination = computed(() => tab.value === "library" && selectedGroup.value?.kind === uploadKind.value ? selectedGroup.value : null);
function rememberUpload(asset) {
    if (!data.value?.assets) return;
    data.value.assets = [asset, ...data.value.assets.filter(entry => entry.id !== asset.id)];
}
function openUploadGroup(group) {
    tab.value = "library";
    category.value = group.kind === "file" ? "documents" : "media";
    selectedGroupId.value = group.id;
}
function previewUpload(asset, opener) {
    openUploadGroup({ id: asset.group_id, kind: asset.kind === "pdf" ? "file" : "image" });
    rememberUpload(asset);
    selection.value = asset;
    selectionIndex.value = 0;
    assetPreviewDialog.value.open(asset, 0, opener);
}
async function reloadUpload(id) {
    if (pendingSync) await pendingSync;
    if (await sync(true)) return data.value?.assets?.find(asset => asset.id === id);
}
const selectedImageIndex = computed(() => selectedGroup.value?.items.findIndex(item => item.id === selection.value?.id) ?? -1);
const sections = computed(() => {
    const search = query.value.trim().toLowerCase();
    const matches = title => title.toLowerCase().includes(search);
    if (assetCategory.value)
        return groups.value.filter(group => matches(group.name) || group.items.some(item => matches(item.title)));
    const items = (data.value?.items || []).filter(item => item.kind === category.value && (matches(item.title) ||
        (item.kind === "lower_third" && item.people?.some(person => matches(person.name) || matches(person.subtitle || "")))));
    return items.length ? [{ id: category.value, items }] : [];
});
function chooseGroup(group) {
    selectedGroupId.value = group.id;
    choose(group.items[0] || null);
}
const libraryGlyphs = {
    song: "song", excerpt: "excerpt", lower_third: "lower_third",
    video: "video", pdf: "file", docx: "file", slides: "file", presentation: "file",
};
const graphicPreview = computed(() => {
    const item = selection.value;
    if (!item || !["lower_third", "song", "excerpt"].includes(item.kind)) return null;
    if (item.kind === "lower_third") return { ...item.config, ...item.people?.[selectionIndex.value], kind: item.kind };
    const index = selectionIndex.value;
    const slide = item.kind === "excerpt" ? item.excerpts?.[index] : {
        body: index ? item.sections?.[index - 1]?.text : item.title,
        reference: index ? "" : item.artist,
    };
    return slide ? { ...item.config, ...slide, kind: item.kind } : null;
});
const selectionPreview = computed(() => {
    const asset = selection.value;
    if (!asset || ["song", "excerpt", "lower_third"].includes(asset.kind))
        return null;
    const result = {
        ...asset,
        opaque: true,
        url:
            asset.source === "r2"
                ? `/studio/media/assets/${asset.id}/file`
                : asset.url,
        page: selectionIndex.value + 1,
        playing: false,
        position: 0,
        anchor_at: Date.now(),
        muted: true,
        fit: "contain",
    };
    if (asset.kind === "slideshow") {
        result.metadata = {
            ...asset.metadata,
            automatic: false,
            slides: asset.metadata.image_ids
                .map((id) => data.value.assets.find((a) => a.id === id))
                .filter(Boolean)
                .map((a) => ({
                    ...a,
                    url:
                        a.source === "r2"
                            ? `/studio/media/assets/${a.id}/file`
                            : a.url,
                })),
        };
        result.position = selectionIndex.value * result.metadata.interval;
    }
    return result;
});
const selectionSlides = computed(() => {
    const item = selection.value;
    if (!item) return [];
    if (item.kind === "song")
        return [item.title, ...(item.sections || []).map((s) => s.text)];
    if (item.kind === "excerpt")
        return (item.excerpts || []).map((e) => e.body);
    if (item.kind === "lower_third")
        return (item.people || []).map(
            (p) => p.name + (p.subtitle ? "\n" + p.subtitle : ""),
        );
    return Array.from(
        {
            length: Math.min(
                500,
                item.kind === "slideshow"
                    ? item.metadata.image_ids.length
                    : item.metadata?.pages || 1,
            ),
        },
        (_, i) =>
            item.kind === "docx"
                ? item.metadata.page_texts[i]
                : `Page ${i + 1}`,
    );
});
function sync(refreshLibrary = false) {
    if (stopped || !online.value || document.hidden || busy.value) return;
    pendingSync ??= fetchState(refreshLibrary).finally(() => { pendingSync = null; });
    return pendingSync;
}
function applyLibraryLanding() {
    if (category.value !== libraryCategory) return;
    if ((category.value === "bible" && !data.value.can_use_bible) ||
        (category.value === "ticker" && !data.value.can_use_ticker)) {
        category.value = "song";
        return;
    }
    const groupId = landing.get("group");
    const itemId = landing.get("item");
    if (category.value === "ticker") {
        selectedGroupId.value = tickerGroups.value.find(group => String(group.id) === groupId)?.id ?? "";
        return;
    }
    const group = groups.value.find(entry => String(entry.id) === groupId);
    if (group) selectedGroupId.value = group.id;
    const items = assetCategory.value ? group?.items : data.value.items?.filter(item => item.kind === category.value);
    const item = items?.find(entry => String(entry.id) === itemId);
    if (item) {
        choose(item);
        const index = Number(landing.get("index"));
        if (Number.isInteger(index) && index >= 0 && index < selectionSlides.value.length) selectionIndex.value = index;
    } else if (group) chooseGroup(group);
}
const refreshing = ref(false);
const productionLabels = { camera: "Active camera", recording: "Recording", stream: "Stream", studio: "Studio connection" };
function productionReading(signal) {
    const reading = data.value?.production_status?.[signal];
    if (!reading?.at) return "Unavailable";
    if (stale.value || now.value - reading.at > 20000) {
        return reading.label + " · Last confirmed " + new Date(reading.at).toLocaleTimeString();
    }
    return reading.label;
}
async function refreshLiveScreen() {
    if (refreshing.value || busy.value) return;
    refreshing.value = true;
    const version = mutationVersion;
    message.value = "";
    error.value = "";
    try {
        if (pendingSync) await pendingSync;
        if (version !== mutationVersion) return;
        const refreshed = await sync(true);
        if (refreshed && version === mutationVersion) message.value = "Live screen refreshed.";
    } finally {
        refreshing.value = false;
    }
}
async function fetchState(refreshLibrary) {
    const version = mutationVersion;
    try {
        const includeLibrary =
            refreshLibrary ||
            !data.value || !librarySyncedAt || !lastSync.value || !!syncError.value ||
            (tab.value === "library" && Date.now() - librarySyncedAt > 30000);
        const result = await api(
            `/studio/companion/state?include_library=${includeLibrary ? 1 : 0}`,
            "GET",
            null,
            {
                signal: AbortSignal.timeout(7000),
            },
        );
        if (!stopped && version === mutationVersion) {
            if (data.value && (data.value.projector_user?.id !== result.projector_user?.id || data.value.paired !== result.paired)) {
                outputChanged.value = true;
                librarySyncedAt = 0;
            }
            syncError.value = "";
            data.value = { ...data.value, ...result };
            if (landingPending && includeLibrary) {
                landingPending = false;
                applyLibraryLanding();
            }
            if (includeLibrary) librarySyncedAt = Date.now();
            lastSync.value = Date.now();
            return true;
        }
    } catch (e) {
        if (!stopped && version === mutationVersion)
            syncError.value = [401, 403, 409].includes(e.status)
                ? e.message
                : "Connection interrupted. Controls pause until the screen reconnects.";
    }
}
async function run(action, { refreshLibrary = true } = {}) {
    if (busy.value) return;
    busy.value = true;
    mutationVersion++;
    error.value = "";
    message.value = "";
    try {
        await action();
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
        await sync(refreshLibrary);
    }
}
async function command(action, extra = {}) {
    if (locked.value) return;
    let succeeded = false;
    const navigating = action === "next" || action === "previous";
    await run(async () => {
        const result = await api("/studio/companion/control", "POST", {
            action,
            expected_operator: data.value.projector_user?.id,
            expected_revision: data.value.live.revision,
            ...extra,
        });
        succeeded = true;
        data.value = { ...data.value, ...result };
        if (online.value && !document.hidden && lastSync.value) lastSync.value = Date.now();
        if (tab.value === "library" && ["item", "media", "bible", "ticker", "lower_third"].includes(action)) {
            tab.value = "control";
            await nextTick();
            liveHeading.value?.focus({ preventScroll: true });
            liveHeading.value?.scrollIntoView({ block: "nearest" });
        }
        if (!navigating) message.value = action === "clear" ? "Output cleared." : "Live screen updated.";
    }, { refreshLibrary: !navigating });
    return succeeded;
}
function correctedItem(saved) {
    data.value.items = data.value.items.map(item => item.id === saved.id ? saved : item);
    selection.value = saved;
}
async function reloadItem(id) {
    if (pendingSync) await pendingSync;
    if (!(await sync(true))) return null;
    return data.value.items.find(item => item.id === id);
}
async function choose(item) {
    selection.value = item;
    const search = query.value.trim().toLowerCase();
    selectionIndex.value = item?.kind === "lower_third" && search
        ? Math.max(0, item.people?.findIndex(person => [person.name, person.subtitle].some(text => text?.toLowerCase().includes(search))) ?? 0)
        : 0;
    await nextTick();
    selectionCard.value?.scrollIntoView({ block: "start", behavior: "auto" });
}
function sendSelected() {
    const item = selection.value;
    if (!item) return;
    const media = !!assetCategory.value;
    const action = item.kind === "lower_third" ? "lower_third" : media ? "media" : "item";
    return command(action, {
        [media ? "asset_id" : "item_id"]: item.id,
        [media ? "asset_version" : "item_version"]: item.version,
        index: selectionIndex.value,
        ...(selectedGroup.value?.kind === "image" ? { image_group_id: selectedGroup.value.id } : {}),
    });
}
async function disconnect() {
    await run(async () => {
        await api("/studio/companion/pair", "DELETE");
        message.value = "Using your own output.";
    });
}
async function revoke(id) {
    await run(() => api(`/studio/companion/pair/${id}`, "DELETE"));
}
function connectivity() {
    mutationVersion++;
    online.value = navigator.onLine;
    lastSync.value = 0;
    librarySyncedAt = 0;
    if (online.value) sync(true);
}
onMounted(() => {
    sync();
    timer = setInterval(() => {
        now.value = Date.now();
        sync();
    }, 1500);
    document.addEventListener("visibilitychange", connectivity);
    window.addEventListener("online", connectivity);
    window.addEventListener("offline", connectivity);
});
onBeforeUnmount(() => {
    stopped = true;
    clearInterval(timer);
    document.removeEventListener("visibilitychange", connectivity);
    window.removeEventListener("online", connectivity);
    window.removeEventListener("offline", connectivity);
});
</script>
<template>
    <main class="companion-page" :data-companion-theme="companionTheme">
        <Head title="CuePath Remote" />
        <header class="companion-header">
            <a href="/" class="companion-brand"
                ><BrandLogo /><strong
                    >CuePath <small>Remote</small></strong
                ></a>
            <div class="companion-header-actions">
                <a :href="studioHref">Open in Studio</a>
            </div>
        </header>
        <div class="companion-dialogs">
            <ProjectorLauncher v-if="data?.projector_user" :key="data.projector_user.id" ref="projectorLauncher"
                modal :user="data.projector_user" :token="data.projector_token" />
            <CompanionStudioSettings ref="studioSettings" :live="data?.live" @saved="sync" />
        </div>
        <div class="companion-status">
            <span :class="{ offline: stale }"
                >●
                {{ connectionLabel }}</span
            ><span
                >{{ outputLabel }}</span
            >
        </div>
        <div v-if="data?.paired" class="companion-pair">
            <button :disabled="busy" @click="disconnect">Disconnect and use my output</button>
        </div>
        <div v-for="pairing in data?.pairings" :key="pairing.id" class="companion-pair">
            <span>Operator connected until {{ new Date(pairing.connected_until).toLocaleTimeString() }}</span>
            <button :disabled="busy" @click="revoke(pairing.id)">Revoke access</button>
        </div>
        <div v-if="outputChanged" class="companion-pair" role="status">
            Output changed to {{ data.target_name }}. Review this output before sending.
            <button :disabled="stale || busy || !librarySyncedAt" @click="outputChanged = false">Use this output</button>
        </div>
        <nav class="companion-tabs" aria-label="Remote tools">
            <button
                v-for="name in ['control', 'library', 'connect']"
                :key="name"
                :aria-current="tab === name ? 'page' : undefined"
                :class="{ active: tab === name }"
                @click="tab = name"
            >
                {{
                    {
                        control: "Control",
                        library: "Library",
                        connect: "Settings",
                    }[name]
                }}
            </button>
        </nav>
        <p v-if="error || syncError" class="companion-error" role="alert">
            {{ error || syncError }}
        </p>
        <p v-if="message && tab !== 'control'" class="companion-message" role="status">
            {{ message }}
        </p>
        <RemoteAssetUpload ref="remoteUpload" :destination="uploadDestination" :may-upload="!!uploadAllowed"
            :target="data?.projector_user?.id" :output-name="data?.target_name" :paired="!!data?.paired"
            :max-bytes="data?.max_upload_bytes" :connected="!stale"
            @ready="rememberUpload" @preview="previewUpload" @destination="openUploadGroup" />
        <RemoteAssetPreview ref="assetPreviewDialog" :target="data?.projector_user?.id" :output-name="data?.target_name"
            :paired="!!data?.paired" :connected="!stale" :locked="locked" :revision="data?.live?.revision"
            :send="command" :reload="reloadUpload" :send-error="error" @page="selectionIndex = $event"
            @sent="liveHeading?.focus({ preventScroll: true })" />
        <section v-if="tab === 'control'" class="companion-content companion-control">
            <div class="companion-title">
                <h1 ref="liveHeading" tabindex="-1">Live screen</h1>
                <span v-if="message" class="cue-feedback" role="status">{{ message }}</span>
                <button class="companion-text" :disabled="busy || refreshing" @click="refreshLiveScreen">
                    <RefreshCw :size="16" />{{ refreshing ? "Refreshing…" : "Refresh" }}
                </button>
            </div>
            <GraphicStage
                :snapshot="data?.live?.snapshot"
                :background="data?.live?.background"
                :ticker="data?.live?.ticker"
                :logo-overlay="data?.live?.logo_overlay"
                :revision="data?.live?.revision"
                :fade="0"
                :reduced="reducedMotion.matches"
                fit
                checker
            />
            <div class="companion-cue-status">
            <p class="page-count" role="status" aria-atomic="true">
                {{
                    cursor
                        ? `Page ${cursor.index + 1} of ${cursor.count}`
                        : "Select content from Library to start slide control."
                }}
            </p>
            <button v-if="data?.live?.snapshot?.kind === 'lower_third'" class="companion-clear"
                :disabled="locked" @click="command('clear_lower_third')">Clear lower third</button>
            <button
                class="companion-clear"
                :disabled="locked"
                @click="command('clear')"
            >
                Clear live screen
            </button>
            </div>
            <RemoteTickerControls v-if="data?.can_use_ticker" :ticker="data.live.ticker" :now="now" :locked="locked" :command="command" />
            <div class="companion-controls">
                <button
                    :disabled="locked || !cursor || cursor.index === 0"
                    @click="command('previous')"
                >
                    <ArrowLeft />Previous</button
                ><button
                    class="next"
                    :disabled="
                        locked || !cursor || cursor.index + 1 >= cursor.count
                    "
                    @click="command('next')"
                >
                    Next<ArrowRight />
                </button>
            </div>
            <details class="production-status">
                <summary>Production status</summary>
                <dl><div v-for="(label, signal) in productionLabels" :key="signal">
                    <dt>{{ label }}</dt>
                    <dd>{{ productionReading(signal) }}</dd>
                </div></dl>
            </details>
            <CompanionSlideStrip v-if="data" :output-label="outputLabel" :connection-label="connectionLabel" :cursor="cursor" :assets="data.assets" :live="data.live" :items="data.items" :notes="data.presenter_notes" :operator="data.projector_user?.id" :locked="locked" :send="command" :error="error" />
        </section>
        <section v-if="tab === 'library'" class="companion-content">
            <div class="companion-title">
                <h1>Your library</h1>
                <button v-if="category === 'ticker' && data?.can_use_ticker && !tickerMemory.draft"
                    class="companion-upload" @click="tickerEditor.open()">Create ticker</button>
                <a class="companion-upload" :href="studioHref">Open in Studio</a>
            </div>
            <label
                >Content<select v-model="category" @change="selectedGroupId = ''; selection = null">
                    <option v-if="data?.can_use_bible" value="bible">Bible</option>
                    <option value="song">Songs</option>
                    <option value="excerpt">Excerpts</option>
                    <option v-if="data?.can_use_lower_third" value="lower_third">Lower thirds</option>
                    <option v-if="data?.can_use_ticker" value="ticker">Tickers</option>
                    <option value="media">Media</option>
                    <option value="documents">Documents</option>
                </select></label
            ><label v-if="category !== 'bible'"
                >Search<input
                    type="search"
                    v-model="query"
                    placeholder="Search your library"
            /></label>
            <RemoteTickerControls v-if="category === 'ticker' && data?.can_use_ticker" :ticker="data.live.ticker" :now="now" :locked="locked" :command="command" />
            <CompanionBible @location="bibleLocation = $event" v-if="category === 'bible' && data?.can_use_bible" :locked="locked" :config="data.bible_config"
                :editions="data.prepared_bible_editions" :operator="data.projector_user?.id" :revision="data.live.revision"
                :output-label="outputLabel" :status="connectionLabel" :send-error="error" :command="command" />
            <template v-else-if="category === 'ticker'">
                <div v-show="!tickerMemory.draft" class="companion-library ticker-library">
                    <div class="library-group-items">
                        <button v-for="group in matchingTickers" :key="group.id" :class="{ chosen: group.id === selectedGroupId }"
                            @click="selectedGroupId = group.id">{{ group.name }} ({{ group.messages.length }})</button>
                    </div>
                    <article v-if="selectedTicker" class="companion-selection">
                        <div class="ticker-heading">
                            <h2>{{ selectedTicker.name }}</h2>
                            <button class="companion-primary" :disabled="locked || !selectedTicker.messages.length"
                                @click="sendTicker(selectedTicker)"><Send :size="15" />Send all</button>
                        </div>
                        <ol aria-label="Ticker messages">
                            <li v-for="(entry, index) in selectedTicker.messages" :key="entry.id">
                                <div class="ticker-message-row"><span>{{ entry.body }}</span>
                                    <button type="button" :disabled="locked" :aria-label="`Send ticker message ${index + 1} to Live`"
                                        title="Send message to Live" @click="sendTicker(selectedTicker, entry)"><Send :size="16" /></button>
                                </div>
                            </li>
                        </ol>
                        <div class="connect-actions">
                            <button class="companion-upload" @click="tickerEditor.open(selectedTicker)">Edit ticker</button>
                        </div>
                    </article>
                    <p v-if="!matchingTickers.length">{{ query.trim() ? 'No matching ticker groups.' : 'No saved ticker groups.' }}</p>
                </div>
                <ContentLibraryEditor v-show="tickerMemory.draft" ref="tickerEditor" kind="ticker"
                    :memory="tickerMemory" :session="tickerSession" :commit="tickerSaved" :remove="tickerRemoved" />
            </template>
            <div v-else class="companion-library">
                <div v-if="assetCategory" class="library-group-items">
                    <button v-for="group in sections" :key="group.id" :class="{ chosen: group.id === selectedGroupId }"
                        @click="chooseGroup(group)">{{ group.name }} ({{ group.items.length }})</button>
                </div>
                <button v-if="uploadDestination && uploadAllowed" class="companion-upload" type="button"
                    :disabled="stale || remoteUpload?.uploadBusy" @click="remoteUpload.pick(uploadDestination, $event.currentTarget)">
                    {{ uploadKind === 'file' ? 'Upload PDF' : 'Upload image' }}
                </button>
                <p v-if="uploadKind && uploadAllowed && !groups.some(group => group.kind === uploadKind)">
                    <a :href="studioHref">{{ uploadKind === 'file' ? 'Create a file group in Studio' : 'Create an image group in Studio' }}</a>
                </p>
                <div v-for="section in (assetCategory ? [] : sections)" :key="section.id">
                <div class="library-group-items">
                <button
                    v-for="item in section.items"
                    :key="item.id"
                    :class="{ chosen: selection?.id === item.id }"
                    :aria-current="selection?.id === item.id ? 'true' : undefined"
                    @click="choose(item)"
                >
                    <strong class="companion-item-title">
                        <CuePathGlyph v-if="libraryGlyphs[item.kind]" :name="libraryGlyphs[item.kind]"
                            :variant="selection?.id === item.id ? 'solid' : 'outline'" :size="17" />
                        {{ item.title }}
                    </strong><small>{{
                        item.kind === "docx"
                            ? "DOCX"
                            : item.kind === "pdf"
                              ? "Document"
                              : item.kind.replace("_", " ")
                    }}</small>
                </button>
                </div>
                </div>
                <p v-if="!sections.length">
                    No matching {{ assetCategory ? category : "items" }}.
                </p>
            </div>
            <article
                v-if="selection || selectedGroup"
                ref="selectionCard"
                class="companion-selection"
            >
                <h2>{{ selectedGroup?.name || selection.title }}</h2>
                <p v-if="!selection">This group has no ready items.</p>
                <template v-else>
                <div v-if="selectedGroup?.kind === 'image'" class="companion-controls">
                    <button :disabled="selectedImageIndex <= 0" @click="choose(selectedGroup.items[selectedImageIndex - 1])">Previous image</button>
                    <button :disabled="selectedImageIndex + 1 >= selectedGroup.items.length" @click="choose(selectedGroup.items[selectedImageIndex + 1])">Next image</button>
                </div>
                <label v-else-if="selectedGroup?.items.length > 1">File<select :value="selection.id"
                    @change="choose(selectedGroup.items.find(item => item.id === $event.target.value))">
                    <option v-for="item in selectedGroup.items" :key="item.id" :value="item.id">{{ item.title }}</option>
                </select></label>
                <p v-if="selection.kind === 'slideshow'">{{ selectionSlides.length }} slides · {{ selection.metadata.interval }} seconds per slide</p>
                <label v-if="selectionSlides.length > 1"
                    >{{ selection.kind === 'lower_third' ? 'Speaker' : 'Slide / page' }}<select v-model.number="selectionIndex">
                        <option
                            v-for="(_, index) in selectionSlides"
                            :key="index"
                            :value="index"
                        >
                            {{ selection.kind === "lower_third" ? selectionSlides[index] : (index + 1) + " / " + selectionSlides.length }}
                        </option>
                    </select></label
                >
                <GraphicStage
                    v-if="selectionPreview"
                    :background="selectionPreview"
                    :revision="'preview'"
                    :fade="0"
                    reduced
                    fit
                    checker
                />
                <GraphicStage v-else-if="graphicPreview" :snapshot="graphicPreview" revision="preview" fit reduced />
                <div class="selection-actions">
                    <RemoteCuePreview v-if="graphicPreview && selectionSlides.length" :item="selection" :index="selectionIndex" :studio-href="studioHref" :connected="!stale"
                        :target="(data.paired ? 'Paired · ' : 'Your output · ') + data.target_name" :operator="data.projector_user.id"
                        :live="data.live" :locked="locked" :error="error" :send="command" :reload="reloadItem" @saved="correctedItem" />
                    <button v-else-if="['image', 'pdf'].includes(selection.kind)" class="companion-upload" type="button"
                        aria-haspopup="dialog" @click="assetPreviewDialog.open(selection, selectionIndex, $event.currentTarget)">Preview</button>
                    <button type="button"
                        class="companion-primary"
                        :disabled="locked || !selectionSlides.length"
                        @click="sendSelected"
                    >
                        <Send :size="15" />Send Live
                    </button>
                </div>
                </template>
            </article>
        </section>
        <section v-if="tab === 'connect'" class="companion-content companion-connect">
            <h1>Connect your output</h1>
            <p class="companion-help">Your projector, OBS and TV can show the same Live programme while you control slides here.</p>
            <div v-if="data" class="connect-destinations">
                <section>
                    <h2>Projector</h2>
                    <p>{{ phone ? "Open the projector link on the laptop connected to your projector. Use this phone to control slides." : "Choose the connected display and open the projector in fullscreen. To present from another computer, copy the projector link." }}</p>
                    <div class="connect-actions">
                        <CompanionCopyLink v-if="phone" :url="data.projector_url" label="Copy projector link" />
                        <button class="companion-upload" @click="projectorLauncher?.show()">{{ phone ? "Project from this device" : "Open projector" }}</button>
                        <CompanionCopyLink v-if="!phone" :url="data.projector_url" label="Copy projector link" />
                    </div>
                </section>
                <section>
                    <h2>OBS</h2>
                    <p>Paste your private output link into an OBS Browser Source.</p>
                    <CompanionCopyLink :url="data.output_url" label="Copy OBS output link" />
                </section>
                <section>
                    <h2>TV</h2>
                    <p>Your TV needs an internet connection to show the Live programme.</p>
                    <CompanionTv :url="tvUrl" :projector="data.projector_url" :receiver-id="castReceiverId" />
                </section>
                <section>
                    <label>Remote appearance
                        <select :value="companionTheme" @change="chooseTheme($event.target.value)">
                            <option value="dark">Dark</option><option value="light">Light</option><option value="aurora">Aurora</option>
                        </select>
                    </label>
                    <h2>Studio settings</h2>
                    <p>Manage your workspace logo and programme appearance.</p>
                    <button :disabled="data.paired" @click="studioSettings.show()">Open Studio settings</button>
                    <small v-if="data.paired">Disconnect from the other operator to edit your settings.</small>
                </section>
            </div>

        </section>
    </main>
</template>
<style scoped>
.companion-page {
    min-height: 100dvh;
    background: var(--cp-page,#0a1732);
    color: var(--cp-ink,#e5e9ff);
    font-family: Arial, sans-serif;
    padding-bottom: 40px;
}
.companion-header {
    padding: 18px max(18px, calc((100vw - 720px) / 2));
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    border-bottom: 1px solid var(--cp-border,#2b4273);
    background: var(--cp-surface,#0f2147);
}
.companion-page a {
    color: inherit;
    text-decoration: none;
}
.companion-brand {
    display: flex;
    gap: 10px;
    align-items: center;
}
.companion-brand strong {
    font-size: 21px;
}
.companion-brand small {
    display: block;
    font-size: 11px;
    color: var(--cp-muted,#aab9e3);
    font-weight: 400;
    margin-top: 4px;
}
.companion-brand :deep(.brand-logo-color) {
    display: none;
}
.companion-brand :deep(.brand-logo-white) {
    display: block;
}
.companion-brand :deep(.brand-logo) {
    width: 32px;
    height: 36px;
}
.companion-header > a:last-child {
    font-size: 13px;
}
.companion-status {
    max-width: 720px;
    margin: auto;
    padding: 13px 18px;
    display: flex;
    justify-content: space-between;
    gap: 16px;
    font-size: 11px;
    color: var(--cp-muted,#b5c3e6);
}
.companion-status > span:first-child {
    color: var(--cp-ok,#b5c83b);
}
.companion-status > span.offline {
    color: var(--cp-danger,#ffb2aa);
}
.companion-tabs {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    max-width: 720px;
    margin: auto;
    border-bottom: 1px solid var(--cp-border,#2b4273);
}
.companion-tabs button {
    min-width:0;
    overflow-wrap:anywhere;
    background: transparent;
    color: var(--cp-muted,#aab9e3);
    border: 0;
    border-bottom: 3px solid transparent;
    border-radius: 0;
    padding: 16px 4px;
    font-weight: 700;
    font-size: 13px;
}
.companion-tabs button.active {
    color: var(--cp-ink,white);
    border-bottom-color: #9db202;
    background: var(--cp-soft,#162b56);
}
.companion-content {
    max-width: 720px;
    margin: auto;
    padding: 20px 18px;
}
.companion-title {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin-bottom: 16px;
}
.companion-page h1 {
    font-size: 23px;
    margin: 0 0 16px;
}
.companion-title h1 {
    margin: 0;
}
.companion-page h2 {
    font-size: 18px;
    margin: 22px 0 14px;
}
.companion-page :deep(.graphic-stage) {
    aspect-ratio: 16/9;
    width: 100%;
    border: 1px solid var(--cp-border,#2b4273);
    border-radius: 9px;
    overflow: hidden;
}
.page-count {
    text-align: center;
    color: var(--cp-muted,#b5c3e6);
    font-size: 13px;
    padding: 8px 0;
}
.companion-page button,
.bible-picker :deep(button) {
    cursor: pointer;
    min-height: 46px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    font: inherit;
    border-radius: 8px;
    touch-action: manipulation;
}
.companion-page button:disabled,
.bible-picker :deep(button:disabled) {
    opacity: 0.4;
    cursor: default;
}
.companion-page button:focus-visible,
.bible-picker :deep(button:focus-visible),
.companion-page a:focus-visible,
.companion-page input:focus-visible,
.companion-page select:focus-visible,
.bible-picker :deep(select:focus-visible),
.companion-page textarea:focus-visible {
    outline: 3px solid #9db202;
    outline-offset: 3px;
}
.companion-controls {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
}
.companion-controls button {
    min-height: 48px;
    background: var(--cp-soft,#1c3261);
    border: 1px solid #8791c7;
    color: var(--cp-ink,white);
    font-weight: 700;
    font-size: 16px;
}
.companion-controls .next {
    background: #9db202;
    color: #101c34;
    border-color: #9db202;
}
.companion-clear {
    width: 100%;
    margin-top: 20px;
    border: 1px solid #b5636a;
    color: var(--cp-danger,#ffd3d3);
    background: var(--cp-warning,#40263e);
    padding: 12px;
}
.companion-help {
    font-size: 13px;
    color: var(--cp-muted,#b5c3e6);
    line-height: 1.6;
    margin: 16px 0;
}
.companion-links {
    display: flex;
    gap: 24px;
    font-size: 13px;
}
.companion-text {
    background: transparent;
    border: 0;
    color: var(--cp-muted,#b5c3e6);
    font-size: 12px !important;
}
.companion-error,
.companion-message {
    max-width: 684px;
    margin: 14px auto;
    padding: 13px 18px;
    background: var(--cp-warning,#442b3f);
    border: 1px solid #ba6777;
    font-size: 13px;
    line-height: 1.5;
    border-radius: 8px;
}
.companion-message {
    background: var(--cp-okbg,#183a3a);
    border-color: #507b63;
}
.companion-upload {
    color: var(--cp-ink,#e5e9ff);
    border: 1px solid var(--cp-border,#5673a4);
    background: var(--cp-soft,#1c3261);
    padding: 10px 16px;
}
.companion-page :deep(.search-results[id^="companion-"]) {
    background: var(--cp-surface, #0b1b3c);
    color: var(--cp-ink, #e5e9ff);
    border-color: var(--cp-border, #5673a4);
    overscroll-behavior: contain;
}
.companion-page :deep(.search-results[id^="companion-"] button),
.companion-page :deep(.search-results[id^="companion-"] p) { color: inherit; }
.companion-page :deep(.search-results[id^="companion-"] button.active) { background: var(--cp-soft, #1c3261); }
.companion-page label,
.bible-picker :deep(label) {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin: 16px 0;
    font-size: 13px;
    font-weight: 700;
}
.companion-page input,
.companion-page select,
.bible-picker :deep(select),
.companion-page textarea {
    font: inherit;
    background: var(--cp-surface,#0b1b3c);
    color: var(--cp-ink,#e5e9ff);
    border: 1px solid var(--cp-border,#5673a4);
    border-radius: 8px;
    padding: 13px;
    width: 100%;
    box-sizing: border-box;
    min-height: 46px;
}
.companion-page textarea {
    line-height: 1.6;
    font-size: 17px;
    resize: vertical;
}
.companion-library {
    display: grid;
    gap: 9px;
    margin-top: 22px;
    max-height: 38dvh;
    overflow: auto;
}
.companion-library .library-group-items > button {
    background: var(--cp-surface,#0f2147);
    border: 1px solid var(--cp-border,#2b4273);
    padding: 15px;
    text-align: left;
    align-items: flex-start;
    flex-direction: column;
    color: var(--cp-ink,#e5e9ff);
}
.companion-item-title {
    display: flex;
    align-items: center;
    gap: 8px;
}
.companion-item-title svg {
    flex-shrink: 0;
}
.companion-library button.chosen {
    background: var(--cp-soft,#253a6c);
    border-color: #9db202;
}
.companion-library small {
    color: var(--cp-muted,#aab9e3);
    font-size: 11px;
    text-transform: capitalize;
}
.companion-selection {
    border-top: 1px solid var(--cp-border,#2b4273);
    margin-top: 25px;
}
.selection-actions, .bible-picker :deep(.selection-actions) {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
    margin-block-start: 16px;
}
.selection-actions > .companion-primary, .bible-picker :deep(.selection-actions > .companion-primary) {
    width: auto;
    margin: 0;
    margin-inline-start: auto;
}
.companion-selection pre {
    font:
        15px/1.6 Arial,
        sans-serif;
    white-space: pre-wrap;
    max-height: 220px;
    overflow: auto;
    padding: 18px;
    background: var(--cp-soft,#13264e);
    border-radius: 8px;
}
.companion-primary,
.bible-picker :deep(.companion-primary) {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    width: fit-content;
    min-height: 44px;
    padding: 6px 10px;
    border-radius: 6px;
    font-size: 13px;
    background: #9db202;
    color: #101c34;
    border: 1px solid #9db202;
    font-weight: 700 !important;
    margin-block: 0;
}
.companion-pair {
    display: flex;
    gap: 12px;
    justify-content: space-between;
    align-items: center;
    margin: 16px 0;
    font-size: 12px;
}
.companion-pair button {
    border: 1px solid #b5636a;
    color: var(--cp-danger,#ffd3d3);
    background: var(--cp-warning,#40263e);
    padding: 8px 12px;
}
.companion-page hr {
    border: 0;
    border-top: 1px solid var(--cp-border,#2b4273);
    margin: 30px 0;
}
@media (min-width: 800px) {
    .companion-content {
        padding-top: 30px;
    }

}
.companion-page
    :is(.primary, .secondary, .companion-clear, .companion-pair button) {
    min-height: var(--cuepath-button-height-lg, 44px);
    border-radius: var(--cuepath-button-radius, 5px);
    padding: var(--cuepath-button-padding-lg, 10px 18px);
    font-size: var(--cuepath-button-font-size-lg, 14px);
    font-weight: var(--cuepath-button-font-weight, 600);
    gap: var(--cuepath-button-gap, 8px);
}
.companion-controls button {
    border-radius: var(--cuepath-button-radius, 5px);
}

.companion-header-actions {display:flex;align-items:center;gap:14px;font-size:14px;}
.companion-dialogs :deep(.projector-actions) {
    --ui-border:var(--cp-border,#53688e); --ui-surface:var(--cp-surface,#102247); --ui-panel:var(--cp-page,#0a1732); --ui-soft:#263755; --ui-ink:var(--cp-ink,#e5e9ff);
}
.companion-dialogs :deep(button) {display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:44px;padding:6px 12px;color:var(--cp-ink,#e5e9ff);background:var(--cp-soft,#1c3261);border:1px solid var(--cp-border,#53688e);border-radius:5px;cursor:pointer;}
.companion-dialogs :deep(button.primary) {color:#101c34;background:#adc113;}
.companion-dialogs :deep(button:disabled) {opacity:.5;}
.companion-dialogs :deep(button:focus-visible) {outline:3px solid var(--cp-ok,#b5c83b);outline-offset:2px;}
.companion-dialogs :deep(.tv-controls input) {padding:8px;background:var(--cp-page,#0a1732);color:var(--cp-ink,white);border:1px solid var(--cp-border,#53688e);border-radius:4px;}
.companion-dialogs :deep(.fullscreen-dialog) {background:var(--cp-surface,#102247);color:var(--cp-ink,#e5e9ff);}
.companion-header {padding-block:8px;}
.companion-control {padding-block:8px;}
.companion-control .companion-title {margin-bottom:4px;}
.companion-control > .graphic-stage {width:min(100%, 63dvh);margin-inline:auto;}
.companion-control .page-count {margin:0;padding:4px;}
.companion-cue-status {display:flex;align-items:center;justify-content:space-between;gap:8px;margin-block:4px;}
.ticker-message-row {display:flex;align-items:center;justify-content:space-between;gap:8px;overflow-wrap:anywhere;}
.companion-cue-status {flex-wrap:wrap;}
.companion-cue-status .page-count {margin-inline-end:auto;}
.companion-cue-status .companion-clear {width:auto;margin:0;background:transparent;border-color:transparent;}
.companion-page:has(.companion-control) .companion-message {padding-block:5px;margin-block:4px;}

.companion-page:has(.companion-control) {padding-bottom:8px;}
.connect-destinations {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,17rem),1fr));gap:12px;}
.connect-destinations section {min-width:0;}
.connect-destinations > section {padding:14px;border:1px solid var(--cp-border,#405680);border-radius:8px;background:var(--cp-surface,#102247);}
.connect-destinations h2 {margin:0 0 6px;}
.connect-destinations p {font-size:14px;line-height:1.45;margin-bottom:10px;}
.connect-actions {display:flex;align-items:start;flex-wrap:wrap;gap:8px;}
.connect-destinations a {text-decoration:underline;}
.connect-destinations :deep(button) {border:1px solid var(--cp-border,#53688e);border-radius:5px;background:var(--cp-soft,#1c3261);color:var(--cp-ink,white);min-height:44px;padding:6px 12px;}
.connect-actions > :first-child:is(button), .connect-actions > :first-child :deep(button) {background:#adc113;color:#101c34;}
/* Keep shared secondary button interactions in the active Remote palette. */
.companion-page :deep(button.secondary:is(:hover, :focus-visible, :active):not(:disabled)) {
    background: var(--remote-action-hover, color-mix(in srgb, var(--cp-soft, #1c3261) 90%, var(--cp-ink, white)));
    color: var(--remote-action-ink, var(--cp-ink, white));
}
.connect-actions > :first-child {
    --remote-action-hover: #bed330;
    --remote-action-ink: #101c34;
}
.connect-destinations :deep(button:focus-visible) {
    outline: 2px solid var(--cp-ink, white);
    outline-offset: 2px;
}
.connect-destinations :deep(input) {color:var(--cp-ink,white);background:var(--cp-page,#0a1732);padding:6px;border:1px solid var(--cp-border,#53688e);}
.companion-dialogs {height:0;}
.cue-feedback {flex:1;min-width:0;color:var(--cp-muted,#b5c3e6);font-size:12px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.ticker-library .connect-actions { flex-wrap: wrap; }
.production-status { margin:12px 0; border-block:1px solid var(--cp-border,#405680); }
.production-status summary { padding:12px 0; cursor:pointer; font-weight:600; }
.production-status dl { margin:0 0 12px; }
.production-status dl div { display:flex; justify-content:space-between; gap:12px; padding:4px 0; }
.production-status dd { margin:0; text-align:end; overflow-wrap:anywhere; }
.ticker-heading { display:flex; align-items:center; justify-content:space-between; gap:12px; }
.ticker-heading h2 { min-width:0; overflow-wrap:anywhere; }
.ticker-heading .companion-primary { width:auto; flex:none; margin:0; }
.ticker-library ol { display:grid; gap:8px; list-style:none; padding:0; margin:12px 0; }
.ticker-library li { padding:8px 12px; border:1px solid var(--cp-border,#405680); border-radius:8px; background:var(--cp-surface,#102247); }
.ticker-message-row button { flex:none; width:44px; height:44px; display:grid; place-items:center; }
.library-group-name { cursor: pointer; padding: 12px 4px; font-weight: 700; }
.library-group-name:focus-visible { outline: 2px solid currentColor; outline-offset: -2px; }
.library-group-items { display: grid; gap: 9px; }
.companion-library details { border-block-end: 1px solid var(--cp-border,#405680); }
.companion-library details[open] > .library-group-items:not(:empty) {
    border-inline-start: 2px solid var(--cp-border,#5673a4);
    margin: 0 0 12px 8px;
    padding-inline-start: 12px;
}
.companion-page[data-companion-theme="light"], .companion-page[data-companion-theme="aurora"] {
    --cp-page:#eff1f8; --cp-surface:#fff; --cp-soft:#e0e6f7; --cp-ink:#12224b; --cp-muted:#445679;
    --cp-danger:#872437; --cp-warning:#f9e6ea; --cp-okbg:#ddf3e7; --cp-ok:#516600; --cp-border:#899bb9; color-scheme:light;
}
.companion-page[data-companion-theme="aurora"] {--cp-page:#e8efd8;--cp-soft:#e1eac6;--cp-surface:#fafcf4;--cp-border:#87976e;}
.companion-page:not([data-companion-theme="dark"]) .companion-brand :deep(.brand-logo-color) {display:block;}
.companion-page:not([data-companion-theme="dark"]) .companion-brand :deep(.brand-logo-white) {display:none;}
</style>
