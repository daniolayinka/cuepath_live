<script setup>
import ContentLibraryEditor from "../Components/ContentLibraryEditor.vue";
import { measureTicker } from "../lib/ticker";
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
    Upload,
    RefreshCw,
} from "lucide-vue-next";
import BrandLogo from "../Components/BrandLogo.vue";
import GraphicStage from "../Components/GraphicStage.vue";
import { api } from "../lib/api";
import { optimiseImage } from "../lib/image-upload";
defineProps({ tvUrl: String, castReceiverId: String });
const data = ref(null),
    error = ref(""),
    syncError = ref(""),
    message = ref(""),
    busy = ref(false),
    tab = ref("control");
const studioSettings = ref(null);
const projectorLauncher = ref(null);
const phone = ref(false);
onMounted(() => {
    phone.value = navigator.userAgentData?.mobile ??
        /iPhone|iPod|Android.*Mobile|Windows Phone/i.test(navigator.userAgent);
});
const category = ref("song"),
    query = ref(""),
    selection = ref(null),
    selectionIndex = ref(0);
const tickerEditor = ref(null);
const tickerMemory = ref({});
const tickerSession = ref({ saving: false });
const tickerGroups = computed(() => data.value?.ticker_groups || []);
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
    message.value = "Ticker group saved.";
}
function tickerRemoved(id) {
    data.value.ticker_groups = tickerGroups.value.filter(group => group.id !== id);
}
function sendTicker(group) {
    if (group?.messages.length) return command("ticker", {
        group_id: group.id, group_revision: group.revision, text_width: measureTicker(group),
    });
}
const now = ref(Date.now()),
    lastSync = ref(0),
    online = ref(navigator.onLine),
    selectionCard = ref(null),
    uploadInput = ref(null),
    progress = ref(0);
let timer,
    pendingSync = null,
    stopped = false,
    uploadRequest,
    librarySyncedAt = 0,
    mutationVersion = 0;
const stale = computed(
    () => !online.value || !data.value || now.value - lastSync.value > 8000,
);
const locked = computed(() => busy.value || stale.value);
const cursor = computed(() =>
    data.value?.cursor &&
    data.value.cursor.revision === data.value?.live?.revision
        ? data.value.cursor
        : null,
);
const assetCategories = {
    media: { kinds: ["image", "video", "slideshow"], accept: ".jpg,.jpeg,.png,.webp,.mp4,.webm", action: "Upload media",
        help: "Choose a JPG, PNG or WebP image, or an MP4 or WebM video." },
    documents: { kinds: ["pdf", "slides", "docx", "presentation"], accept: ".pdf,.pptx,.docx", action: "Upload document",
        help: "Choose a PDF, PPTX or DOCX up to 20 MB. DOCX uploads become landscape text pages without images or Word formatting." },
};
const assetCategory = computed(() => assetCategories[category.value]);
const sections = computed(() => {
    const search = query.value.trim().toLowerCase();
    const matches = title => title.toLowerCase().includes(search);
    if (!assetCategory.value) {
        const items = (data.value?.items || []).filter(item => item.kind === category.value && matches(item.title));
        return items.length ? [{ id: category.value, items }] : [];
    }
    const groups = new Map((data.value?.groups || [])
        .filter(group => category.value === "documents" ? group.kind === "file" : ["image", "video", "slideshow"].includes(group.kind))
        .map(group => [group.id, { ...group, items: [] }]));
    for (const asset of data.value?.assets || []) {
        if (!assetCategory.value.kinds.includes(asset.kind)) continue;
        const group = groups.get(asset.group_id);
        if (group && (matches(group.name) || matches(asset.title))) group.items.push(asset);
    }
    return [...groups.values()].filter(group => group.items.length || matches(group.name));
});
const uploadDialog = ref(null);
const pendingFile = ref(null);
const uploadName = ref("");
const destination = ref("");
const newGroupName = ref("");
const uploadKind = computed(() => category.value === "documents" ? "file" :
    pendingFile.value?.type.startsWith("image/") ? "image" : "video");
const destinations = computed(() => (data.value?.groups || []).filter(group =>
    group.kind === uploadKind.value || (uploadKind.value === "image" && group.kind === "slideshow")));
function prepareUpload(event) {
    const file = event.target.files[0];
    event.target.value = "";
    if (!file) return;
    pendingFile.value = file;
    uploadName.value = file.name.slice(0, 160);
    destination.value = "";
    newGroupName.value = "";
    error.value = "";
    uploadDialog.value.showModal();
}
const libraryGlyphs = {
    song: "song", excerpt: "excerpt", lower_third: "lower_third",
    video: "video", pdf: "file", docx: "file", slides: "file", presentation: "file",
};
const selectionPreview = computed(() => {
    const asset = selection.value;
    if (!asset || ["song", "excerpt", "lower_third"].includes(asset.kind))
        return null;
    const result = {
        ...asset,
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
async function resizeDocument(event) {
    if (!selection.value || busy.value) return;
    const id = selection.value.id;
    await run(async () => {
        selection.value = await api(`/studio/documents/${id}/size`, "PATCH", {
            font_size: Number(event.target.value),
        });
        selectionIndex.value = 0;
        message.value = "Text pages resized. Review and send to Live to apply.";
    });
}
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
    if (stopped || document.hidden || busy.value) return;
    pendingSync ??= fetchState(refreshLibrary).finally(() => { pendingSync = null; });
    return pendingSync;
}
const refreshing = ref(false);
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
            !data.value ||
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
            syncError.value = "";
            data.value = { ...data.value, ...result };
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
            expected_revision: data.value.live.revision,
            ...extra,
        });
        succeeded = true;
        data.value = { ...data.value, ...result };
        lastSync.value = Date.now();
        if (!navigating) message.value = action === "clear" ? "Output cleared." : "Live screen updated.";
    }, { refreshLibrary: !navigating });
    return succeeded;
}
async function choose(item) {
    selection.value = item;
    selectionIndex.value = 0;
    await nextTick();
    selectionCard.value?.scrollIntoView({ block: "start", behavior: "auto" });
}
function sendSelected() {
    const item = selection.value;
    if (!item) return;
    const media = !!assetCategory.value;
    return command(media ? "media" : "item", {
        [media ? "asset_id" : "item_id"]: item.id,
        index: selectionIndex.value,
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
async function upload() {
    let file = pendingFile.value;
    if (!file) return;
    await run(async () => {
        if (category.value === "documents") {
            if (!/\.(pdf|pptx|docx)$/i.test(file.name)) throw Error("Choose a PDF, PPTX or DOCX document.");
            if (file.size > 20 * 1024 * 1024)
                throw Error("Choose a document under 20 MB.");
        } else if (!["image/jpeg", "image/png", "image/webp", "video/mp4", "video/webm"].includes(file.type)) {
            throw Error("Choose a JPG, PNG or WebP image, or an MP4 or WebM video.");
        }
        const title = uploadName.value.trim();
        if (!title || !destination.value) throw Error("Enter a name and choose a group.");
        if (destination.value === "new") {
            const group = await api("/studio/media/groups", "POST", { name: newGroupName.value.trim(), kind: uploadKind.value });
            destination.value = group.id;
            data.value.groups = [...(data.value.groups || []), group];
        }
        const groupId = destination.value;
        if (category.value === "documents") {
            const body = new FormData();
            body.append("document", file);
            body.append("title", title);
            body.append("group_id", groupId);
            const asset = await api("/studio/documents", "POST", body);
            selection.value = asset;
            selectionIndex.value = 0;
            category.value = "documents";
            tab.value = "library";
        } else {
            file = await optimiseImage(file);
            const mime = file.type;
            const signed = await api("/studio/media/uploads", "POST", {
                title, group_id: groupId,
                content_type: mime,
                size: file.size,
            });
            try {
                await new Promise((resolve, reject) => {
                    const xhr = (uploadRequest = new XMLHttpRequest());
                    xhr.open("PUT", signed.url);
                    xhr.timeout = 30 * 60 * 1000;
                    for (const [name, value] of Object.entries(
                        signed.headers || {},
                    ))
                        xhr.setRequestHeader(
                            name,
                            Array.isArray(value)
                                ? value.join(",")
                                : String(value),
                        );
                    xhr.upload.onprogress = (e) => {
                        if (e.lengthComputable)
                            progress.value = Math.round(
                                (e.loaded / e.total) * 100,
                            );
                    };
                    xhr.onload = () =>
                        xhr.status >= 200 && xhr.status < 300
                            ? resolve()
                            : reject(
                                  Error(
                                      "Upload was rejected. Retry or check storage configuration.",
                                  ),
                              );
                    xhr.onerror = () =>
                        reject(
                            Error(
                                "The upload connection failed. Please retry.",
                            ),
                        );
                    xhr.ontimeout = () =>
                        reject(Error("Upload timed out. Please retry."));
                    xhr.onabort = () => reject(Error("Upload cancelled."));
                    xhr.send(file);
                });
                const asset = await api(
                    `/studio/media/assets/${signed.asset.id}/complete`,
                    "POST",
                    {},
                );
                selection.value = asset;
                selectionIndex.value = 0;
                category.value = "media";
                tab.value = "library";
            } catch (e) {
                await api(
                    `/studio/media/assets/${signed.asset.id}`,
                    "DELETE",
                ).catch(() => {});
                throw e;
            } finally {
                uploadRequest = null;
                progress.value = 0;
            }
        }
        uploadDialog.value.close();
        pendingFile.value = null;
        query.value = "";
        message.value = "Upload ready. Review it, then send to Live.";
    });
}
function connectivity() {
    online.value = navigator.onLine;
    if (online.value) sync();
}
onMounted(() => {
    sync();
    timer = setInterval(() => {
        now.value = Date.now();
        sync();
    }, 1500);
    window.addEventListener("online", connectivity);
    window.addEventListener("offline", connectivity);
});
onBeforeUnmount(() => {
    stopped = true;
    clearInterval(timer);
    uploadRequest?.abort();
    window.removeEventListener("online", connectivity);
    window.removeEventListener("offline", connectivity);
});
</script>
<template>
    <main class="companion-page">
        <Head title="Phone companion · CuePath" />
        <header class="companion-header">
            <a href="/" class="companion-brand"
                ><BrandLogo /><strong
                    >CuePath <small>Companion</small></strong
                ></a>
            <div class="companion-header-actions">
                <a href="/">Open Studio</a>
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
                {{ stale ? "Connecting / controls paused" : "Connected" }}</span
            ><span
                >{{ data?.paired ? "Paired" : "Your output" }} ·
                {{ data?.target_name || "…" }}</span
            >
        </div>
        <div v-if="data?.paired" class="companion-pair">
            <button :disabled="busy" @click="disconnect">Disconnect and use my output</button>
        </div>
        <div v-for="pairing in data?.pairings" :key="pairing.id" class="companion-pair">
            <span>Operator connected until {{ new Date(pairing.connected_until).toLocaleTimeString() }}</span>
            <button :disabled="busy" @click="revoke(pairing.id)">Revoke access</button>
        </div>
        <nav class="companion-tabs" aria-label="Companion tools">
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
        <section v-if="tab === 'control'" class="companion-content companion-control">
            <div class="companion-title">
                <h1>Live screen</h1>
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
            <button
                class="companion-clear"
                :disabled="locked"
                @click="command('clear')"
            >
                Clear live screen
            </button>
            </div>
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
            <CompanionSlideStrip v-if="data" :cursor="cursor" :live="data.live" :items="data.items" :operator="data.projector_user?.id" :locked="locked" :send="command" :error="error" />
        </section>
        <section v-if="tab === 'library'" class="companion-content">
            <div class="companion-title">
                <h1>Your library</h1>
                <button v-if="category === 'ticker' && data?.can_use_ticker && !tickerMemory.draft"
                    class="companion-upload" @click="tickerEditor.open()">Create group</button>
                <button v-if="assetCategory"
                    :disabled="busy"
                    class="companion-upload"
                    @click="uploadInput.click()"
                >
                    <Upload :size="17" />{{ assetCategory.action }}
                </button>
            </div>
            <input
                type="file"
                ref="uploadInput"
                hidden
                v-if="assetCategory"
                :accept="assetCategory.accept"
                @change="prepareUpload"
            />
            <dialog ref="uploadDialog" class="upload-dialog" aria-labelledby="upload-title" @cancel="busy && $event.preventDefault()" @close="pendingFile = null">
                <form v-if="pendingFile" @submit.prevent="upload">
                    <h2 id="upload-title">{{ assetCategory.action }}</h2>
                    <fieldset :disabled="busy">
                        <label>Library name<input autofocus required maxlength="160" v-model="uploadName"></label>
                        <label>Group<select required v-model="destination">
                            <option value="" disabled>Choose a group</option>
                            <option v-for="group in destinations" :key="group.id" :value="group.id">{{ group.name }}</option>
                            <option value="new">Create a group…</option>
                        </select></label>
                        <label v-if="destination === 'new'">New group name<input required maxlength="160" v-model="newGroupName"></label>
                        <button type="submit" class="companion-upload" :disabled="!uploadName.trim() || !destination || (destination === 'new' && !newGroupName.trim())">Upload</button>
                        <button type="button" class="companion-upload" @click="uploadDialog.close()">Cancel</button>
                    </fieldset>
                    <p v-if="busy" role="status">{{ progress ? `Uploading ${progress}%` : "Preparing upload…" }}</p>
                    <p v-if="error" role="alert">{{ error }}</p>
                </form>
            </dialog>
            <p v-if="assetCategory" class="companion-help">{{ assetCategory.help }}</p>
            <label
                >Content<select v-model="category" @change="selection = null">
                    <option value="song">Songs</option>
                    <option value="excerpt">Excerpts</option>
                    <option value="lower_third">Lower thirds</option>
                    <option v-if="data?.can_use_ticker" value="ticker">Tickers</option>
                    <option value="media">Media</option>
                    <option value="documents">Documents</option>
                </select></label
            ><label
                >Search<input
                    type="search"
                    v-model="query"
                    placeholder="Search your library"
            /></label>
            <button v-if="data?.can_use_ticker && data.live?.ticker" class="companion-upload"
                :disabled="locked" @click="command('stop_ticker')">Stop ticker · {{ data.live.ticker.name }}</button>
            <template v-if="category === 'ticker'">
                <div v-show="!tickerMemory.draft" class="companion-library ticker-library">
                    <details v-for="group in matchingTickers" :key="group.id + Boolean(query.trim())"
                        :open="query.trim() ? true : undefined">
                        <summary class="library-group-name">{{ group.name }} ({{ group.messages.length }})</summary>
                        <div class="library-group-items">
                            <ol v-if="group.messages.length" aria-label="Ticker messages">
                                <li v-for="entry in group.messages" :key="entry.id">{{ entry.body }}</li>
                            </ol>
                            <div class="connect-actions">
                                <button class="companion-upload" @click="tickerEditor.open(group)">Edit group</button>
                                <button class="companion-primary" :disabled="locked || !group.messages.length"
                                    @click="sendTicker(group)"><Send :size="18" />Send ticker to Live</button>
                            </div>
                        </div>
                    </details>
                    <p v-if="!matchingTickers.length">{{ query.trim() ? 'No matching ticker groups.' : 'No saved ticker groups.' }}</p>
                </div>
                <ContentLibraryEditor v-show="tickerMemory.draft" ref="tickerEditor" kind="ticker"
                    :memory="tickerMemory" :session="tickerSession" :commit="tickerSaved" :remove="tickerRemoved" />
            </template>
            <div v-else class="companion-library">
                <component v-for="section in sections" :key="section.id + Boolean(query.trim())"
                    :is="section.name ? 'details' : 'div'" :open="section.name && query.trim() ? true : undefined">
                <summary v-if="section.name" class="library-group-name">{{ section.name }} ({{ section.items.length }})</summary>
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
                </component>
                <p v-if="!sections.length">
                    No matching {{ assetCategory ? category : "items" }}.
                </p>
            </div>
            <article
                v-if="selection"
                ref="selectionCard"
                class="companion-selection"
            >
                <h2>{{ selection.title }}</h2>
                <label
                    >Slide / page<select v-model.number="selectionIndex">
                        <option
                            v-for="(_, index) in selectionSlides"
                            :key="index"
                            :value="index"
                        >
                            {{ index + 1 }} / {{ selectionSlides.length }}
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
                <pre v-else>{{ selectionSlides[selectionIndex] }}</pre>
                <label v-if="selection.kind === 'docx'"
                    >Presentation text size<select
                        :value="selection.metadata.font_size"
                        :disabled="busy"
                        @change="resizeDocument"
                    >
                        <option
                            v-for="size in [32, 40, 52, 64, 76, 88]"
                            :key="size"
                            :value="size"
                        >
                            {{ size }} px
                        </option>
                    </select></label
                >
                <button
                    class="companion-primary"
                    :disabled="locked || !selectionSlides.length"
                    @click="sendSelected"
                >
                    <Send :size="18" />Send to Live
                </button>
                <p class="companion-help">
                    After sending, use the Control tab for Previous and Next.
                </p>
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
    background: #0a1732;
    color: #e5e9ff;
    font-family: Arial, sans-serif;
    padding-bottom: 40px;
}
.companion-header {
    padding: 18px max(18px, calc((100vw - 720px) / 2));
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    border-bottom: 1px solid #2b4273;
    background: #0f2147;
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
    color: #aab9e3;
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
    color: #b5c3e6;
}
.companion-status > span:first-child {
    color: #b5c83b;
}
.companion-status > span.offline {
    color: #ffb2aa;
}
.companion-tabs {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    max-width: 720px;
    margin: auto;
    border-bottom: 1px solid #2b4273;
}
.companion-tabs button {
    background: transparent;
    color: #aab9e3;
    border: 0;
    border-bottom: 3px solid transparent;
    border-radius: 0;
    padding: 16px 4px;
    font-weight: 700;
    font-size: 13px;
}
.companion-tabs button.active {
    color: white;
    border-bottom-color: #9db202;
    background: #162b56;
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
.companion-page .graphic-stage {
    aspect-ratio: 16/9;
    width: 100%;
    border: 1px solid #2b4273;
    border-radius: 9px;
    overflow: hidden;
}
.page-count {
    text-align: center;
    color: #b5c3e6;
    font-size: 13px;
    padding: 8px 0;
}
.companion-page button {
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
.companion-page button:disabled {
    opacity: 0.4;
    cursor: default;
}
.companion-page button:focus-visible,
.companion-page a:focus-visible,
.companion-page input:focus-visible,
.companion-page select:focus-visible,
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
    background: #1c3261;
    border: 1px solid #8791c7;
    color: white;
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
    color: #ffd3d3;
    background: #40263e;
    padding: 12px;
}
.companion-help {
    font-size: 13px;
    color: #b5c3e6;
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
    color: #b5c3e6;
    font-size: 12px !important;
}
.companion-error,
.companion-message {
    max-width: 684px;
    margin: 14px auto;
    padding: 13px 18px;
    background: #442b3f;
    border: 1px solid #ba6777;
    font-size: 13px;
    line-height: 1.5;
    border-radius: 8px;
}
.companion-message {
    background: #183a3a;
    border-color: #507b63;
}
.companion-upload {
    color: #e5e9ff;
    border: 1px solid #5673a4;
    background: #1c3261;
    padding: 10px 16px;
}
.companion-page label {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin: 16px 0;
    font-size: 13px;
    font-weight: 700;
}
.companion-page input,
.companion-page select,
.companion-page textarea {
    font: inherit;
    background: #0b1b3c;
    color: #e5e9ff;
    border: 1px solid #5673a4;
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
    background: #0f2147;
    border: 1px solid #2b4273;
    padding: 15px;
    text-align: left;
    align-items: flex-start;
    flex-direction: column;
    color: #e5e9ff;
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
    background: #253a6c;
    border-color: #9db202;
}
.companion-library small {
    color: #aab9e3;
    font-size: 11px;
    text-transform: capitalize;
}
.companion-selection {
    border-top: 1px solid #2b4273;
    margin-top: 25px;
}
.companion-selection pre {
    font:
        15px/1.6 Arial,
        sans-serif;
    white-space: pre-wrap;
    max-height: 220px;
    overflow: auto;
    padding: 18px;
    background: #13264e;
    border-radius: 8px;
}
.companion-primary {
    width: 100%;
    padding: 16px;
    background: #9db202;
    color: #101c34;
    border: 1px solid #9db202;
    font-weight: 700 !important;
    margin-top: 18px;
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
    color: #ffd3d3;
    background: #40263e;
    padding: 8px 12px;
}
.companion-page hr {
    border: 0;
    border-top: 1px solid #2b4273;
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
    --ui-border:#53688e; --ui-surface:#102247; --ui-panel:#0a1732; --ui-soft:#263755; --ui-ink:#e5e9ff;
}
.companion-dialogs :deep(button) {display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:44px;padding:6px 12px;color:#e5e9ff;background:#1c3261;border:1px solid #53688e;border-radius:5px;cursor:pointer;}
.companion-dialogs :deep(button.primary) {color:#101c34;background:#adc113;}
.companion-dialogs :deep(button:disabled) {opacity:.5;}
.companion-dialogs :deep(button:focus-visible) {outline:3px solid #b5c83b;outline-offset:2px;}
.companion-dialogs :deep(.tv-controls input) {padding:8px;background:#0a1732;color:white;border:1px solid #53688e;border-radius:4px;}
.companion-dialogs :deep(.fullscreen-dialog) {background:#102247;color:#e5e9ff;}
.companion-header {padding-block:8px;}
.companion-control {padding-block:8px;}
.companion-control .companion-title {margin-bottom:4px;}
.companion-control > .graphic-stage {width:min(100%, 63dvh);margin-inline:auto;}
.companion-control .page-count {margin:0;padding:4px;}
.companion-cue-status {display:flex;align-items:center;justify-content:space-between;gap:8px;margin-block:4px;}
.companion-cue-status .companion-clear {width:auto;margin:0;background:transparent;border-color:transparent;}
.companion-page:has(.companion-control) .companion-message {padding-block:5px;margin-block:4px;}

.companion-page:has(.companion-control) {padding-bottom:8px;}
.connect-destinations {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,17rem),1fr));gap:12px;}
.connect-destinations section {min-width:0;}
.connect-destinations > section {padding:14px;border:1px solid #405680;border-radius:8px;background:#102247;}
.connect-destinations h2 {margin:0 0 6px;}
.connect-destinations p {font-size:14px;line-height:1.45;margin-bottom:10px;}
.connect-actions {display:flex;align-items:start;flex-wrap:wrap;gap:8px;}
.connect-destinations a {text-decoration:underline;}
.connect-destinations :deep(button) {border:1px solid #53688e;border-radius:5px;background:#1c3261;color:white;min-height:44px;padding:6px 12px;}
.connect-actions > :first-child:is(button), .connect-actions > :first-child :deep(button) {background:#adc113;color:#101c34;}
.connect-destinations :deep(input) {color:white;background:#0a1732;padding:6px;border:1px solid #53688e;}
.companion-dialogs {height:0;}
.cue-feedback {flex:1;min-width:0;color:#b5c3e6;font-size:12px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.upload-dialog {margin:auto;width:min(26rem,92vw);max-height:90dvh;overflow:auto;padding:18px;color:#e5e9ff;background:#102247;border:1px solid #53688e;border-radius:8px;}
.upload-dialog::backdrop {background:#0009;}
.upload-dialog fieldset {display:grid;gap:10px;border:0;padding:0;}
.ticker-library .connect-actions { flex-wrap: wrap; }
.ticker-library ol { list-style: decimal; padding-inline-start: 24px; overflow-wrap: anywhere; }
.library-group-name { cursor: pointer; padding: 12px 4px; font-weight: 700; }
.library-group-name:focus-visible { outline: 2px solid currentColor; outline-offset: -2px; }
.library-group-items { display: grid; gap: 9px; }
.companion-library details { border-block-end: 1px solid #405680; }
.companion-library details[open] > .library-group-items:not(:empty) {
    border-inline-start: 2px solid #5673a4;
    margin: 0 0 12px 8px;
    padding-inline-start: 12px;
}
</style>
