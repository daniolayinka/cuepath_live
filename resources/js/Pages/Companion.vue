<script setup>
import CuePathGlyph from "../Components/CuePathGlyph.vue";
import { ref, computed, onMounted, onBeforeUnmount, nextTick } from "vue";
import { Head } from "@inertiajs/vue3";
import {
    ArrowLeft,
    ArrowRight,
    Send,
    Upload,
    Link2,
    Unlink,
    RefreshCw,
} from "lucide-vue-next";
import BrandLogo from "../Components/BrandLogo.vue";
import GraphicStage from "../Components/GraphicStage.vue";
import { api } from "../lib/api";
import { optimiseImage } from "../lib/image-upload";
const data = ref(null),
    error = ref(""),
    syncError = ref(""),
    message = ref(""),
    busy = ref(false),
    tab = ref("control");
const category = ref("song"),
    query = ref(""),
    selection = ref(null),
    selectionIndex = ref(0),
    announcement = ref("");
const pairingCode = ref(""),
    code = ref(""),
    codeExpires = ref(0),
    now = ref(Date.now()),
    lastSync = ref(0),
    online = ref(navigator.onLine),
    selectionCard = ref(null),
    uploadInput = ref(null),
    progress = ref(0);
let timer,
    syncing = false,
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
const items = computed(() =>
    (category.value === "media"
        ? data.value?.assets || []
        : (data.value?.items || []).filter(
              (item) => item.kind === category.value,
          )
    ).filter((item) =>
        item.title.toLowerCase().includes(query.value.toLowerCase()),
    ),
);
const libraryGlyphs = {
    song: "song", excerpt: "excerpt", lower_third: "lower_third",
    video: "video", pdf: "file", docx: "file", slides: "file",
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
async function sync(refreshLibrary = false) {
    if (syncing || stopped || document.hidden || busy.value) return;
    syncing = true;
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
        }
    } catch (e) {
        if (!stopped && version === mutationVersion)
            syncError.value = [401, 403, 409].includes(e.status)
                ? e.message
                : "Connection interrupted. Controls pause until the screen reconnects.";
    } finally {
        syncing = false;
    }
}
async function run(action) {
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
        await sync(true);
    }
}
async function command(action, extra = {}) {
    if (locked.value) return;
    await run(async () => {
        const result = await api("/studio/companion/control", "POST", {
            action,
            expected_revision: data.value.live.revision,
            ...extra,
        });
        data.value = { ...data.value, ...result };
        lastSync.value = Date.now();
        message.value =
            action === "clear" ? "Output cleared." : "Live screen updated.";
    });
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
    const media = [
        "video",
        "image",
        "pdf",
        "docx",
        "slides",
        "slideshow",
    ].includes(item.kind);
    return command(media ? "media" : "item", {
        [media ? "asset_id" : "item_id"]: item.id,
        index: selectionIndex.value,
    });
}
async function issueCode() {
    await run(async () => {
        const result = await api("/studio/companion/code", "POST");
        code.value = result.code;
        codeExpires.value = Date.now() + result.expires_in * 1000;
    });
}
async function pair() {
    await run(async () => {
        await api("/studio/companion/pair", "POST", {
            code: pairingCode.value.replace(/\s/g, "").toUpperCase(),
        });
        pairingCode.value = "";
        message.value = "Connected to the operator’s output.";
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
async function upload(event) {
    let file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;
    await run(async () => {
        if (/\.(pdf|pptx|docx)$/i.test(file.name)) {
            if (file.size > 20 * 1024 * 1024)
                throw Error("Choose a document under 20 MB.");
            const body = new FormData();
            body.append("document", file);
            const asset = await api("/studio/documents", "POST", body);
            selection.value = asset;
            selectionIndex.value = 0;
            category.value = "media";
            tab.value = "library";
        } else {
            file = await optimiseImage(file);
            const mime = file.type;
            if (
                ![
                    "image/jpeg",
                    "image/png",
                    "image/webp",
                    "video/mp4",
                    "video/webm",
                ].includes(mime)
            )
                throw Error("Choose an image, MP4, WebM, PDF, PPTX or DOCX.");
            const signed = await api("/studio/media/uploads", "POST", {
                title: file.name.slice(0, 160),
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
                ></a
            ><a href="/">Studio ↗</a>
        </header>
        <div class="companion-status">
            <span :class="{ offline: stale }"
                >●
                {{ stale ? "Connecting / controls paused" : "Connected" }}</span
            ><span
                >{{ data?.paired ? "Paired" : "Your output" }} ·
                {{ data?.target_name || "…" }}</span
            >
        </div>
        <nav class="companion-tabs" aria-label="Companion tools">
            <button
                v-for="name in ['control', 'library', 'announce', 'connect']"
                :key="name"
                :aria-current="tab === name ? 'page' : undefined"
                :class="{ active: tab === name }"
                @click="tab = name"
            >
                {{
                    {
                        control: "Control",
                        library: "Library",
                        announce: "Announce",
                        connect: "Connect",
                    }[name]
                }}
            </button>
        </nav>
        <p v-if="error || syncError" class="companion-error" role="alert">
            {{ error || syncError }}
        </p>
        <p v-if="message" class="companion-message" role="status">
            {{ message }}
        </p>
        <section v-if="tab === 'control'" class="companion-content">
            <div class="companion-title">
                <h1>Live screen</h1>
                <button class="companion-text" :disabled="busy" @click="sync">
                    <RefreshCw :size="16" />Refresh
                </button>
            </div>
            <GraphicStage
                :snapshot="data?.live?.snapshot"
                :background="data?.live?.background"
                :ticker="data?.live?.ticker"
                :revision="data?.live?.revision"
                :fade="0"
                reduced
                fit
                checker
            />
            <p class="page-count">
                {{
                    cursor
                        ? `Page ${cursor.index + 1} of ${cursor.count}`
                        : "Select content from Library to start slide control."
                }}
            </p>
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
            <button
                class="companion-clear"
                :disabled="locked"
                @click="command('clear')"
            >
                Clear live screen
            </button>
            <p class="companion-help">
                Controls update this output only. If another operator changes
                it, review the new screen before sending another cue.
            </p>
            <div class="companion-links">
                <a
                    v-if="data"
                    :href="data.projector_url"
                    target="_blank"
                    rel="noopener"
                    >Open projector ↗</a
                ><a
                    v-if="data"
                    :href="data.output_url"
                    target="_blank"
                    rel="noopener"
                    title="Open the live output for a browser source such as OBS"
                    >Live output link ↗</a
                >
            </div>
        </section>
        <section v-if="tab === 'library'" class="companion-content">
            <div class="companion-title">
                <h1>Your library</h1>
                <button
                    :disabled="busy"
                    class="companion-upload"
                    @click="uploadInput.click()"
                >
                    <Upload :size="17" />Upload
                </button>
            </div>
            <input
                type="file"
                ref="uploadInput"
                hidden
                accept=".pdf,.pptx,.docx,.jpg,.jpeg,.png,.webp,.mp4,.webm"
                @change="upload"
            />
            <p v-if="busy" role="status">
                {{
                    progress
                        ? `Uploading ${progress}%`
                        : "Preparing… Please keep this page open."
                }}
            </p>
            <p class="companion-help">
                Documents: PDF, PPTX and DOCX up to 20 MB. DOCX becomes
                landscape text pages; images and Word formatting are omitted.
            </p>
            <label
                >Content<select v-model="category" @change="selection = null">
                    <option value="song">Songs</option>
                    <option value="excerpt">Excerpts</option>
                    <option value="lower_third">Lower thirds</option>
                    <option value="media">Media & documents</option>
                </select></label
            ><label
                >Search<input
                    type="search"
                    v-model="query"
                    placeholder="Search your library"
            /></label>
            <div class="companion-library">
                <button
                    v-for="item in items"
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
                <p v-if="!items.length">
                    No matching content yet. Upload a file or add content in the
                    studio.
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
        <section v-if="tab === 'announce'" class="companion-content">
            <h1>Quick announcement</h1>
            <p class="companion-help">
                Adds a text overlay to the selected output. Review your message
                before sending.
            </p>
            <label
                >Announcement<textarea
                    v-model="announcement"
                    maxlength="1200"
                    rows="7"
                    placeholder="Type your announcement…"
                /></label
            ><small>{{ announcement.length }} / 1200</small
            ><button
                class="companion-primary"
                :disabled="locked || !announcement.trim()"
                @click="command('announcement', { text: announcement })"
            >
                <Send :size="18" />Send announcement to Live
            </button>
        </section>
        <section v-if="tab === 'connect'" class="companion-content">
            <h1>Connect your phone</h1>
            <p class="companion-help">
                Sign in on your phone with the same account to control your
                output. To control another team member’s output, enter the code
                shown on their device. Both accounts must belong to this
                workspace.
            </p>
            <template v-if="data?.paired"
                ><p>
                    Connected to {{ data.target_name }} for up to eight hours.
                </p>
                <button
                    class="companion-clear"
                    :disabled="busy"
                    @click="disconnect"
                >
                    <Unlink :size="18" />Disconnect · use my output
                </button></template
            >
            <form v-else @submit.prevent="pair">
                <label
                    >Pairing code<input
                        v-model="pairingCode"
                        autocapitalize="characters"
                        autocomplete="off"
                        maxlength="8"
                        placeholder="8-character code" /></label
                ><button
                    class="companion-primary"
                    :disabled="busy || pairingCode.length !== 8"
                >
                    <Link2 :size="18" />Connect to operator
                </button>
            </form>
            <hr />
            <h2>Let a phone control your output</h2>
            <button
                class="companion-upload"
                :disabled="busy"
                @click="issueCode"
            >
                Generate pairing code
            </button>
            <p v-if="code && now < codeExpires" class="pairing-code">
                {{ code
                }}<small
                    >Expires in
                    {{ Math.ceil((codeExpires - now) / 1000) }} seconds · one
                    use</small
                >
            </p>
            <p v-else-if="code">Code expired. Generate a new one.</p>
            <div
                v-for="pairing in data?.pairings || []"
                :key="pairing.id"
                class="companion-pair"
            >
                <span
                    >Connected phone · expires
                    {{
                        new Date(pairing.connected_until).toLocaleTimeString()
                    }}</span
                ><button :disabled="busy" @click="revoke(pairing.id)">
                    Revoke
                </button>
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
    grid-template-columns: repeat(4, 1fr);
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
    min-height: 100px;
    background: #1c3261;
    border: 1px solid #8791c7;
    color: white;
    font-weight: 700;
    font-size: 20px;
    flex-direction: column;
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
.companion-library button {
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
.pairing-code {
    font: bold 32px monospace;
    letter-spacing: 0.12em;
    color: #c3d141;
    text-align: center;
    border: 1px dashed #8791c7;
    padding: 24px;
    border-radius: 8px;
}
.pairing-code small {
    font:
        11px Arial,
        sans-serif;
    letter-spacing: normal;
    display: block;
    color: #aab9e3;
    margin-top: 15px;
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
    .companion-controls button {
        min-height: 120px;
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
</style>
