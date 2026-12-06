<script setup>
import {
    computed,
    ref,
    watch,
    onMounted,
    onBeforeUnmount,
    nextTick,
} from "vue";
import {
    Video,
    Save,
    Send,
    Eye,
    Image,
    FileText,
    Plus,
    Search,
    Upload,
    FolderOpen,
    Play,
    Pause,
    Square,
    SkipBack,
    SkipForward,
    Trash2,
    Link2,
    RefreshCw,
    Volume2,
} from "lucide-vue-next";
import { api } from "../lib/api";
import { inspectPdf } from "../lib/pdf";
import { mediaPosition } from "../lib/media";
import PdfPage from "./PdfPage.vue";
const props = defineProps({
    kind: String,
    active: Boolean,
    live: Object,
    busy: Boolean,
    clockOffset: Number,
    memory: { type: Object, default: () => ({}) },
});
const emit = defineEmits(["preview", "ready", "live", "error", "send"]);
const groups = ref([]),
    groupName = ref(props.memory.groupName || ""),
    groupDraft = ref(
        props.memory.groupDraft ??
            (!props.memory.groupId && !props.memory.selectedId),
    ),
    addingItem = ref(props.memory.addingItem ?? true),
    savedGroupName = ref(props.memory.savedGroupName || ""),
    groupId = ref(props.memory.groupId || ""),
    assets = ref([]),
    cloudReady = ref(false),
    loading = ref(false),
    working = ref(false),
    error = ref(""),
    notice = ref("");
const selectedId = ref(props.memory.selectedId || ""),
    query = ref(props.memory.query || ""),
    mode = ref(props.memory.mode === "playback" ? "playback" : "link"),
    link = ref(props.memory.link || ""),
    title = ref(props.memory.title || ""),
    linkKind = ref(
        props.memory.linkKind || (props.kind === "file" ? "pdf" : "video"),
    );
const fileInput = ref(null),
    progress = ref(0),
    uploading = ref(false),
    uploadFile = ref(null),
    uploadAsset = ref(null),
    maxUpload = ref(524288000);
const keepGraphics = ref(false);
const previewPlaying = ref(false),
    previewPosition = ref(0),
    previewAnchor = ref(Date.now()),
    page = ref(props.memory.page || 1),
    pages = ref(1),
    fit = ref("contain"),
    loop = ref(false),
    volume = ref(1),
    muted = ref(false),
    now = ref(Date.now()),
    seek = ref(0),
    pageWindow = ref(0);
let request,
    clockTimer,
    noticeTimer,
    sharedTimer,
    fetching = false,
    mutationVersion = 0;
const all = computed(() => assets.value);
const sectionAssets = computed(() =>
    all.value.filter((a) =>
        props.kind === "file"
            ? ["pdf", "slides"].includes(a.kind)
            : ["video", "image"].includes(a.kind),
    ),
);
const sectionGroups = computed(() =>
    groups.value.filter((g) => g.kind === props.kind),
);
const activeGroup = computed(() =>
    sectionGroups.value.find((g) => g.id === groupId.value),
);
const groupChoices = computed(() => [
    ...(sectionAssets.value.some((a) => !a.group_id)
        ? [{ id: "", name: "Ungrouped" }]
        : []),
    ...sectionGroups.value,
]);
const filteredGroups = computed(() =>
    groupChoices.value.filter(
        (g) =>
            g.name.toLowerCase().includes(query.value.toLowerCase()) ||
            sectionAssets.value.some(
                (a) =>
                    (a.group_id || "") === g.id &&
                    a.title.toLowerCase().includes(query.value.toLowerCase()),
            ),
    ),
);
const rows = computed(() =>
    groupDraft.value
        ? []
        : sectionAssets.value.filter(
              (a) => (a.group_id || "") === groupId.value,
          ),
);
function groupCount(id) {
    return sectionAssets.value.filter((a) => (a.group_id || "") === id).length;
}
function newGroup() {
    mutationVersion++;
    groupDraft.value = true;
    groupId.value = "";
    groupName.value = "";
    savedGroupName.value = "";
    selectedId.value = "";
    addingItem.value = true;
    mode.value = "link";
    title.value = "";
    link.value = "";
}
function chooseGroup(id) {
    groupDraft.value = false;
    groupId.value = id;
    groupName.value = activeGroup.value?.name || "Ungrouped";
    savedGroupName.value = groupName.value;
    selectedId.value = rows.value[0]?.id || "";
    mode.value = "link";
    addingItem.value = !rows.value.length;
}
async function ensureGroup() {
    if (!groupDraft.value) return;
    if (!groupName.value.trim())
        throw Error("Enter a group name before adding an item.");
    mutationVersion++;
    const group = await api("/studio/media/groups", "POST", {
        name: groupName.value.trim(),
        kind: props.kind,
    });
    groups.value.push(group);
    groupId.value = group.id;
    groupDraft.value = false;
    groupName.value = group.name;
    savedGroupName.value = group.name;
}
async function saveGroup() {
    working.value = true;
    mutationVersion++;
    error.value = "";
    try {
        if (groupDraft.value) await ensureGroup();
        else if (activeGroup.value) {
            const updated = await api(
                `/studio/media/groups/${groupId.value}`,
                "PATCH",
                { name: groupName.value.trim() },
            );
            groups.value = groups.value.map((g) =>
                g.id === updated.id ? updated : g,
            );
            savedGroupName.value = updated.name;
        }
        flash("Group saved.");
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
async function sendAsset(asset) {
    selectedId.value = asset.id;
    await nextTick();
    emit("send");
}
async function removeGroup() {
    const group = activeGroup.value;
    if (
        !confirm(
            `Remove “${group.name}”? Its files will remain available in Ungrouped.`,
        )
    )
        return;
    try {
        mutationVersion++;
        await api(`/studio/media/groups/${group.id}`, "DELETE");
        for (const a of all.value)
            if (a.group_id === group.id) a.group_id = null;
        groups.value = groups.value.filter((g) => g.id !== group.id);
        if (sectionAssets.value.some((a) => !a.group_id)) chooseGroup("");
        else newGroup();
    } catch (e) {
        error.value = e.message;
    }
}
async function moveToGroup(event) {
    mutationVersion++;
    const asset = selected.value;
    const id = event.target.value;
    try {
        await api(`/studio/media/assets/${asset.id}/group`, "PATCH", {
            group_id: id || null,
        });
        asset.group_id = id || null;
        groupId.value = id;
    } catch (e) {
        error.value = e.message;
        event.target.value = asset.group_id || "";
    }
}
const selected = computed(() =>
    all.value.find((a) => a.id === selectedId.value),
);
const liveBackground = computed(() => props.live?.background);
const selectedLive = computed(
    () => selected.value && liveBackground.value?.id === selected.value.id,
);
const livePosition = computed(() =>
    selectedLive.value
        ? mediaPosition(
              liveBackground.value,
              now.value + (props.clockOffset || 0),
              selected.value.metadata?.duration || 0,
          )
        : 0,
);
const livePlaying = computed(
    () =>
        !!liveBackground.value?.playing &&
        (!selected.value?.metadata?.duration ||
            liveBackground.value.loop ||
            livePosition.value < selected.value.metadata.duration - 0.08),
);
const sourceUrl = computed(() =>
    selected.value?.source === "r2"
        ? `/studio/media/assets/${selected.value.id}/file`
        : selected.value?.url,
);
const preview = computed(() =>
    selected.value?.status === "ready"
        ? {
              ...selected.value,
              keep_graphics: keepGraphics.value,
              url: sourceUrl.value,
              page: page.value,
              fit: fit.value,
              playing: previewPlaying.value,
              position: previewPosition.value,
              anchor_at: previewAnchor.value,
              loop: loop.value,
              volume: volume.value,
              muted: true,
          }
        : null,
);
const ready = computed(
    () =>
        !!selected.value && selected.value.status === "ready" && !working.value,
);
const pageNumbers = computed(() =>
    Array.from(
        { length: Math.min(12, Math.max(0, pages.value - pageWindow.value)) },
        (_, i) => pageWindow.value + i + 1,
    ),
);
watch(preview, (value) => emit("preview", value), {
    deep: true,
    immediate: true,
});
watch(ready, (value) => emit("ready", value), { immediate: true });
watch(
    [
        selectedId,
        query,
        mode,
        page,
        groupId,
        groupDraft,
        groupName,
        savedGroupName,
        title,
        link,
        addingItem,
        linkKind,
    ],
    () =>
        Object.assign(props.memory, {
            groupId: groupId.value,
            groupDraft: groupDraft.value,
            groupName: groupName.value,
            savedGroupName: savedGroupName.value,
            title: title.value,
            link: link.value,
            addingItem: addingItem.value,
            linkKind: linkKind.value,
            selectedId: selectedId.value,
            query: query.value,
            mode: mode.value,
            page: page.value,
        }),
);
watch(
    () => props.active,
    (active) => {
        if (active) load(true);
        if (!active && previewPlaying.value) {
            previewPosition.value = mediaPosition(preview.value);
            previewAnchor.value = Date.now();
            previewPlaying.value = false;
        }
    },
);
let previousSelection = props.memory.selectedId || "";
watch(
    () => selected.value?.id,
    (id) => {
        if (!id) return;
        const asset = selected.value;
        previewPlaying.value = false;
        previewPosition.value = 0;
        previewAnchor.value = Date.now();
        if (id !== previousSelection) page.value = 1;
        previousSelection = id;
        pages.value = asset?.metadata?.pages || 1;
        page.value = Math.max(1, Math.min(page.value, pages.value));
        pageWindow.value = 0;
        seek.value = 0;
    },
);
function flash(message) {
    notice.value = message;
    clearTimeout(noticeTimer);
    noticeTimer = setTimeout(() => (notice.value = ""), 4000);
}
function clock(seconds) {
    seconds = Math.max(0, Math.floor(seconds || 0));
    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, "0")}`;
}
function reconcile(previous, incoming) {
    const known = new Map(previous.map((row) => [row.id, row]));
    return incoming.map((row) =>
        JSON.stringify(known.get(row.id)) === JSON.stringify(row)
            ? known.get(row.id)
            : row,
    );
}
async function load(silent = false) {
    if (fetching) return;
    fetching = true;
    if (!silent) {
        loading.value = true;
        error.value = "";
    }
    const version = mutationVersion;
    try {
        const data = await api("/studio/media", "GET", undefined, {
            signal: AbortSignal.timeout(10000),
        });
        cloudReady.value = data.cloud_ready;
        maxUpload.value = data.max_upload_bytes;
        if (version !== mutationVersion || working.value || uploading.value)
            return;
        assets.value = reconcile(assets.value, data.assets);
        groups.value = reconcile(groups.value, data.groups || []);
        if (groupDraft.value) return;
        if (groupId.value && !activeGroup.value) {
            groupDraft.value = true;
            selectedId.value = "";
            error.value =
                "This group was removed by another team member. Save your group to keep editing.";
            return;
        }
        if (!groupName.value || groupName.value === savedGroupName.value) {
            groupName.value = activeGroup.value?.name || "Ungrouped";
            savedGroupName.value = groupName.value;
        }
        if (!rows.value.some((a) => a.id === selectedId.value))
            selectedId.value = rows.value[0]?.id || "";
    } catch (e) {
        if (!silent) error.value = e.message;
    } finally {
        fetching = false;
        if (!silent) loading.value = false;
    }
}
async function addLink() {
    mutationVersion++;
    working.value = true;
    error.value = "";
    try {
        await ensureGroup();
        const asset = await api("/studio/media/assets", "POST", {
            group_id: groupId.value || null,
            title: title.value.trim(),
            kind: linkKind.value,
            url: link.value.trim(),
        });
        assets.value.unshift(asset);
        selectedId.value = asset.id;
        mode.value = "link";
        addingItem.value = false;
        link.value = "";
        title.value = "";
        flash("Link added.");
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
function mime(file) {
    return (
        file.type ||
        {
            mp4: "video/mp4",
            webm: "video/webm",
            jpg: "image/jpeg",
            jpeg: "image/jpeg",
            png: "image/png",
            webp: "image/webp",
            pdf: "application/pdf",
        }[file.name.split(".").pop().toLowerCase()] ||
        ""
    );
}
async function metadata(file) {
    const type = mime(file);
    if (type === "application/pdf") return { pages: await inspectPdf(file) };
    if (type.startsWith("video/"))
        return new Promise((resolve) => {
            const el = document.createElement("video"),
                url = URL.createObjectURL(file);
            let timer;
            const done = () => {
                clearTimeout(timer);
                const duration = Number.isFinite(el.duration)
                    ? el.duration
                    : null;
                el.removeAttribute("src");
                el.load();
                URL.revokeObjectURL(url);
                resolve({ duration });
            };
            el.preload = "metadata";
            el.onloadedmetadata = done;
            el.onerror = done;
            timer = setTimeout(done, 6000);
            el.src = url;
        });
    return {};
}
async function chooseUpload(event) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (file) {
        uploadFile.value = file;
        uploadAsset.value = null;
        await upload();
    }
}
async function upload(localFile) {
    const file = localFile instanceof File ? localFile : uploadFile.value;
    if (!file) return;
    if (uploadFile.value !== file) uploadAsset.value = null;
    uploadFile.value = file;
    error.value = "";
    uploading.value = true;
    working.value = true;
    progress.value = 0;
    try {
        mutationVersion++;
        await ensureGroup();
        if (file.size > maxUpload.value)
            throw Error(
                `Choose a file smaller than ${Math.round(maxUpload.value / 1048576)} MB.`,
            );
        const meta = await metadata(file);
        const type = mime(file);
        const signed = uploadAsset.value
            ? await api(
                  `/studio/media/assets/${uploadAsset.value.id}/resume`,
                  "POST",
              )
            : await api("/studio/media/uploads", "POST", {
                  group_id: groupId.value || null,
                  title: file.name.slice(0, 160),
                  content_type: type,
                  size: file.size,
              });
        uploadAsset.value = signed.asset;
        if (!assets.value.some((a) => a.id === signed.asset.id))
            assets.value.unshift(signed.asset);
        await new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            request = xhr;
            xhr.open("PUT", signed.url);
            xhr.timeout = 30 * 60 * 1000;
            for (const [name, value] of Object.entries(signed.headers || {}))
                xhr.setRequestHeader(
                    name,
                    Array.isArray(value) ? value.join(",") : String(value),
                );
            xhr.upload.onprogress = (e) => {
                if (e.lengthComputable)
                    progress.value = Math.round((e.loaded / e.total) * 100);
            };
            xhr.onload = () =>
                xhr.status >= 200 && xhr.status < 300
                    ? resolve()
                    : reject(
                          Error(
                              "R2 rejected the upload. Check the bucket credentials and CORS policy, then retry.",
                          ),
                      );
            xhr.onerror = () =>
                reject(
                    Error(
                        "Upload could not reach R2. Check the connection and bucket CORS policy.",
                    ),
                );
            xhr.ontimeout = () =>
                reject(
                    Error(
                        "The upload timed out. Retry on a stable connection.",
                    ),
                );
            xhr.onabort = () =>
                reject(
                    Error(
                        "Upload cancelled. You can retry or remove the unfinished item.",
                    ),
                );
            xhr.send(file);
        });
        const asset = await api(
            `/studio/media/assets/${signed.asset.id}/complete`,
            "POST",
            meta,
        );
        assets.value = assets.value.map((a) => (a.id === asset.id ? asset : a));
        groupId.value = asset.group_id || "";
        selectedId.value = asset.id;
        mode.value = "link";
        addingItem.value = false;
        uploadFile.value = null;
        uploadAsset.value = null;
        flash("File uploaded.");
    } catch (e) {
        error.value = e.message;
    } finally {
        request = null;
        uploading.value = false;
        working.value = false;
    }
}
function togglePreview() {
    const position = mediaPosition(
        preview.value,
        Date.now(),
        selected.value?.metadata?.duration || 0,
    );
    previewPosition.value = position;
    previewAnchor.value = Date.now();
    previewPlaying.value = !previewPlaying.value;
}
function previewSeek() {
    previewPosition.value = Number(seek.value);
    previewAnchor.value = Date.now();
}
async function publish() {
    if (!ready.value)
        throw Error(
            "Choose an available file or public link before sending to Live.",
        );
    return await api("/studio/media/live", "POST", {
        asset_id: selected.value.id,
        keep_graphics: keepGraphics.value,
        playing: selected.value.kind === "video",
        page: page.value,
        position: previewPosition.value,
        fit: fit.value,
        loop: loop.value,
        muted: muted.value,
        volume: volume.value,
    });
}
async function control(action, extra = {}) {
    if (!selectedLive.value) return;
    working.value = true;
    error.value = "";
    try {
        const state = await api("/studio/media/live", "PATCH", {
            asset_id: selected.value.id,
            playback_id: liveBackground.value.playback_id,
            action,
            ...extra,
        });
        emit("live", state);
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
async function stop() {
    working.value = true;
    try {
        emit("live", await api("/studio/media/live", "DELETE"));
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
async function remove() {
    mutationVersion++;
    const asset = selected.value;
    if (!asset) return;
    if (
        !confirm(
            `Remove “${asset.title}” from the library${asset.source === "r2" ? " and its uploaded file" : ""}?`,
        )
    )
        return;
    working.value = true;
    try {
        await api(`/studio/media/assets/${asset.id}`, "DELETE");
        assets.value = assets.value.filter((a) => a.id !== asset.id);
        selectedId.value = rows.value[0]?.id || "";
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
function leave(event) {
    if (uploading.value) {
        event.preventDefault();
        event.returnValue = "";
    }
}
onMounted(() => {
    load();
    clockTimer = setInterval(() => (now.value = Date.now()), 500);
    sharedTimer = setInterval(() => {
        if (
            props.active &&
            !working.value &&
            !uploading.value &&
            !document.hidden
        )
            void load(true);
    }, 5000);
    window.addEventListener("beforeunload", leave);
});
onBeforeUnmount(() => {
    request?.abort();
    clearInterval(clockTimer);
    clearInterval(sharedTimer);
    clearTimeout(noticeTimer);
    window.removeEventListener("beforeunload", leave);
});
function rememberMetadata(data) {
    const asset = all.value.find((a) => a.id === data.id);
    if (!asset) return;
    const meta = {};
    if (Number.isFinite(data.duration) && data.duration > 0)
        meta.duration = data.duration;
    if (Number.isInteger(data.pages) && data.pages > 0) meta.pages = data.pages;
    if (!Object.keys(meta).some((key) => asset.metadata?.[key] !== meta[key]))
        return;
    mutationVersion++;
    asset.metadata = { ...(asset.metadata || {}), ...meta };
    if (asset.id === selectedId.value && meta.pages) pages.value = meta.pages;
    if (asset.source !== "r2")
        api(`/studio/media/assets/${asset.id}/metadata`, "PATCH", meta).catch(
            () => {},
        );
}
defineExpose({ publish, rememberMetadata });
</script>
<template>
    <div class="media-workspace">
        <aside class="library panel">
            <div class="panel-heading">
                <div>
                    <p class="eyebrow">YOUR LIBRARY</p>
                    <h2>{{ kind === "file" ? "Files" : "Video & images" }}</h2>
                </div>
                <span class="count">{{ sectionGroups.length }}</span>
            </div>
            <div class="media-library-actions">
                <button class="new-item" :disabled="working" @click="newGroup">
                    <Plus :size="16" />Create group
                </button>
            </div>
            <input
                ref="fileInput"
                type="file"
                class="media-file-input"
                :accept="
                    kind === 'file'
                        ? '.pdf'
                        : '.mp4,.webm,.jpg,.jpeg,.png,.webp'
                "
                @change="chooseUpload"
            />
            <div class="library-search">
                <Search :size="14" /><input
                    v-model="query"
                    placeholder="Search media…"
                    aria-label="Search media"
                />
            </div>
            <div class="library-items">
                <p v-if="loading" class="media-help">Loading library…</p>
                <button
                    v-for="group in filteredGroups"
                    :key="group.id"
                    class="library-item"
                    :class="{ selected: !groupDraft && groupId === group.id }"
                    @click="chooseGroup(group.id)"
                >
                    <span class="item-symbol"><FolderOpen :size="17" /></span>
                    <span class="item-description"
                        ><strong>{{ group.name }}</strong
                        ><small
                            >{{ groupCount(group.id) }}
                            {{
                                groupCount(group.id) === 1 ? "item" : "items"
                            }}</small
                        ></span
                    >
                </button>
            </div>
            <footer class="library-note">
                <span class="tiny-dot"></span
                >{{
                    cloudReady
                        ? "File uploads available"
                        : "File uploads unavailable"
                }}
            </footer>
        </aside>
        <section class="editor panel">
            <div class="panel-heading">
                <div>
                    <p class="eyebrow">PREPARE</p>
                    <h2>
                        {{
                            groupDraft
                                ? "Create a group"
                                : activeGroup?.name || "Ungrouped"
                        }}
                    </h2>
                </div>
            </div>
            <div class="media-group-toolbar">
                <label
                    >Group name<input
                        v-model="groupName"
                        aria-label="Group name"
                        maxlength="160"
                        placeholder="e.g. Sunday service"
                        :disabled="!groupDraft && !activeGroup"
                /></label>
            </div>
            <nav class="editor-tabs media-tabs" aria-label="Media settings">
                <button
                    :class="{ active: mode === 'link' }"
                    @click="mode = 'link'"
                >
                    <FolderOpen :size="13" />{{
                        kind === "file" ? "Files" : "Videos"
                    }}</button
                ><button
                    :class="{ active: mode === 'playback' }"
                    @click="mode = 'playback'"
                >
                    {{ kind === "file" ? "Pages" : "Playback" }}
                </button>
            </nav>
            <div class="editor-scroll">
                <p v-if="error" class="media-notice error" role="alert">
                    {{ error }}
                </p>
                <div v-if="uploading" class="media-upload">
                    <progress
                        :value="progress"
                        max="100"
                        aria-label="Upload progress"
                    ></progress
                    ><span>{{ progress }}% · uploading</span
                    ><button class="text-button" @click="request?.abort()">
                        Cancel upload
                    </button>
                </div>
                <button
                    v-if="uploadFile && !uploading"
                    class="secondary"
                    @click="upload()"
                >
                    <RefreshCw :size="14" />Retry upload
                </button>
                <template v-if="mode === 'link'">
                    <div class="field-row">
                        <h3>
                            {{ kind === "file" ? "Files" : "Videos & images" }}
                            <small>{{ rows.length }}</small>
                        </h3>
                        <button
                            class="text-button"
                            @click="addingItem = !addingItem"
                        >
                            <Plus :size="14" />Add item
                        </button>
                    </div>
                    <p class="field-help">
                        Click an item to preview it, then send it to Live.
                    </p>
                    <div class="media-items">
                        <div
                            v-for="asset in rows"
                            :key="asset.id"
                            class="media-item"
                            :data-asset-id="asset.id"
                            :class="{ chosen: selectedId === asset.id }"
                        >
                            <button
                                class="media-item-select"
                                @click="selectedId = asset.id"
                            >
                                <component
                                    :is="
                                        asset.kind === 'video'
                                            ? Video
                                            : asset.kind === 'image'
                                              ? Image
                                              : FileText
                                    "
                                    :size="17"
                                /><span
                                    ><strong>{{ asset.title }}</strong
                                    ><small>{{
                                        asset.source === "r2"
                                            ? "Uploaded file"
                                            : "Public link"
                                    }}</small></span
                                >
                            </button>
                            <button
                                class="icon-button"
                                :aria-label="
                                    selectedId === asset.id
                                        ? 'Send background to Live'
                                        : `Send ${asset.title} to Live`
                                "
                                :disabled="
                                    asset.status !== 'ready' || working || busy
                                "
                                @click="sendAsset(asset)"
                            >
                                <Send :size="15" />
                            </button>
                            <button
                                class="icon-button"
                                :aria-label="`Open ${asset.title} settings`"
                                @click="
                                    selectedId = asset.id;
                                    mode = 'playback';
                                "
                            >
                                <Eye :size="15" />
                            </button>
                        </div>
                    </div>
                    <form
                        v-if="addingItem"
                        class="media-add-form"
                        @submit.prevent="addLink"
                    >
                        <h3>
                            Add
                            {{
                                kind === "file" ? "a file" : "a video or image"
                            }}
                        </h3>
                        <div class="media-library-actions">
                            <button
                                type="button"
                                class="new-item"
                                :disabled="working || !cloudReady"
                                @click="fileInput.click()"
                            >
                                <Upload :size="16" />Upload file
                            </button>
                        </div>

                        <label
                            >Item name<input
                                v-model="title"
                                maxlength="160"
                                placeholder="e.g. Sunday welcome"
                                required /></label
                        ><label
                            >Type<select v-model="linkKind">
                                <template v-if="kind === 'file'"
                                    ><option value="pdf">PDF link</option>
                                    <option value="slides">
                                        Published Google Slides embed
                                    </option></template
                                ><template v-else
                                    ><option value="video">
                                        Video / YouTube / HLS stream
                                    </option>
                                    <option value="image">
                                        Image link
                                    </option></template
                                >
                            </select></label
                        ><label
                            >Public link<input
                                v-model="link"
                                type="url"
                                placeholder="https://…"
                                required
                        /></label>
                        <p class="field-help">
                            {{
                                kind === "file"
                                    ? "PDF links need cross-origin access. Google Slides must be published to web; use PDF for page thumbnails and slide-by-slide control."
                                    : "Use an embeddable YouTube video, browser-compatible MP4/WebM file, HLS stream or image. Third-party sources must allow playback and cross-origin access."
                            }}
                        </p>
                        <button
                            class="secondary"
                            :disabled="working || !title.trim() || !link.trim()"
                        >
                            <Plus :size="15" />Add to group
                        </button>
                        <button
                            type="button"
                            class="text-button"
                            @click="addingItem = false"
                        >
                            Cancel
                        </button>
                    </form>
                </template>
                <template v-else-if="selected">
                    <h3>{{ selected.title }}</h3>
                    <label
                        >Move to group<select
                            :value="selected.group_id || ''"
                            aria-label="Move to group"
                            @change="moveToGroup"
                        >
                            <option
                                v-for="group in groupChoices"
                                :key="group.id"
                                :value="group.id"
                            >
                                {{ group.name }}
                            </option>
                        </select></label
                    >
                    <button
                        class="secondary"
                        :disabled="!ready || working || busy"
                        @click="emit('send')"
                    >
                        <Send :size="14" />Send background to Live
                    </button>
                    <button
                        class="text-button"
                        :disabled="working || selectedLive"
                        @click="remove"
                    >
                        Remove item
                    </button>
                    <p
                        v-if="selected.status === 'uploading'"
                        class="field-help"
                    >
                        This upload has not finished. Retry it before sending to
                        Live.
                    </p>
                    <template v-if="selected.kind === 'video'"
                        ><div class="field-row">
                            <h3>Preview · sound muted</h3>
                            <button class="secondary" @click="togglePreview">
                                <component
                                    :is="previewPlaying ? Pause : Play"
                                    :size="14"
                                />{{
                                    previewPlaying
                                        ? "Pause preview"
                                        : "Play preview"
                                }}
                            </button>
                        </div>
                        <label v-if="selected.metadata?.duration"
                            >Preview position · {{ clock(seek)
                            }}<input
                                v-model.number="seek"
                                type="range"
                                min="0"
                                :max="selected.metadata.duration"
                                step="0.1"
                                @change="previewSeek" /></label
                        ><label class="media-checkbox"
                            ><input type="checkbox" v-model="loop" />Loop when
                            sent live</label
                        ><label class="media-checkbox"
                            ><input type="checkbox" v-model="muted" />Mute when
                            sent live</label
                        ></template
                    >
                    <template v-if="selected.kind === 'pdf'"
                        ><div class="field-row">
                            <h3>PDF pages</h3>
                            <span>{{ page }} / {{ pages }}</span>
                        </div>
                        <label
                            >Go to page<input
                                v-model.number="page"
                                type="number"
                                min="1"
                                :max="pages"
                        /></label>
                        <div class="media-pages">
                            <button
                                v-for="number in pageNumbers"
                                :key="selected.id + ':' + number"
                                :class="{ chosen: page === number }"
                                :aria-label="`Preview page ${number}`"
                                @click="page = number"
                            >
                                <PdfPage
                                    :url="sourceUrl"
                                    :page="number"
                                    thumbnail
                                    @loaded="pages = $event.pages"
                                /><span>{{ number }}</span>
                            </button>
                        </div>
                        <div class="field-row">
                            <button
                                class="text-button"
                                :disabled="pageWindow === 0"
                                @click="
                                    pageWindow = Math.max(0, pageWindow - 12)
                                "
                            >
                                Previous pages</button
                            ><button
                                class="text-button"
                                :disabled="pageWindow + 12 >= pages"
                                @click="pageWindow += 12"
                            >
                                More pages
                            </button>
                        </div></template
                    >
                    <label class="media-overlay-option"
                        ><input type="checkbox" v-model="keepGraphics" />Keep
                        live text over this media</label
                    >
                    <p v-if="selected.kind === 'slides'" class="field-help">
                        Published Google Slides is shown as an embedded
                        presentation. For operator-controlled page selection and
                        thumbnails, export it as PDF and add that file.
                    </p>
                    <label
                        >Fit to screen<select v-model="fit">
                            <option value="contain">
                                Fit · preserve the full image
                            </option>
                            <option value="cover">
                                Fill · crop to fill the screen
                            </option>
                        </select></label
                    >
                    <p class="field-help">
                        The preview does not change Live. Send this background
                        live, then choose text in another section. Enable
                        Transparent background in its Design tab to show media
                        underneath.
                    </p>
                    <template v-if="selectedLive"
                        ><div class="editor-divider"></div>
                        <h3>Live playback</h3>
                        <div
                            v-if="selected.kind === 'video'"
                            class="media-live-actions"
                        >
                            <button
                                class="secondary"
                                :disabled="working"
                                @click="control(livePlaying ? 'pause' : 'play')"
                            >
                                <component
                                    :is="livePlaying ? Pause : Play"
                                    :size="14"
                                />{{
                                    livePlaying ? "Pause live" : "Play live"
                                }}</button
                            ><span>{{ clock(livePosition) }}</span
                            ><label v-if="selected.metadata?.duration"
                                >Seek live<input
                                    type="range"
                                    min="0"
                                    :max="selected.metadata.duration"
                                    step="0.1"
                                    :value="livePosition"
                                    @change="
                                        control('seek', {
                                            position: Number(
                                                $event.target.value,
                                            ),
                                        })
                                    " /></label
                            ><label
                                >Live volume<input
                                    type="range"
                                    min="0"
                                    max="1"
                                    step="0.05"
                                    :value="liveBackground.volume"
                                    @change="
                                        control('settings', {
                                            volume: Number($event.target.value),
                                        })
                                    " /></label
                            ><button
                                class="text-button"
                                @click="
                                    control('settings', {
                                        muted: !liveBackground.muted,
                                    })
                                "
                            >
                                {{
                                    liveBackground.muted
                                        ? "Unmute live"
                                        : "Mute live"
                                }}
                            </button>
                        </div>
                        <div v-if="selected.kind === 'pdf'" class="field-row">
                            <button
                                class="secondary"
                                :disabled="liveBackground.page <= 1 || working"
                                @click="
                                    control('page', {
                                        page: liveBackground.page - 1,
                                    })
                                "
                            >
                                <SkipBack :size="14" />Previous live</button
                            ><button
                                class="secondary"
                                :disabled="
                                    liveBackground.page >= pages || working
                                "
                                @click="
                                    control('page', {
                                        page: liveBackground.page + 1,
                                    })
                                "
                            >
                                Next live<SkipForward :size="14" />
                            </button>
                        </div>
                        <button
                            class="secondary"
                            :disabled="working"
                            @click="stop"
                        >
                            <Square :size="14" />Stop background
                        </button></template
                    >
                </template>
                <p v-else class="field-help">
                    Select an item in the library to preview and prepare it.
                </p>
            </div>
            <footer class="editor-footer">
                <button
                    class="secondary"
                    :disabled="
                        working ||
                        !groupName.trim() ||
                        (!groupDraft && !activeGroup)
                    "
                    @click="saveGroup"
                >
                    <Save :size="15" />Save group
                </button>
                <span
                    v-if="notice"
                    class="inline-status"
                    role="status"
                    :title="notice"
                    >{{ notice }}</span
                >
                <button
                    v-if="activeGroup"
                    class="icon-button danger"
                    aria-label="Delete group"
                    :disabled="working"
                    @click="removeGroup"
                >
                    <Trash2 :size="17" />
                </button>
            </footer>
        </section>
    </div>
</template>
<style scoped>
.media-group-toolbar {
    flex: none;
    padding: 16px 18px 0;
}
.media-group-toolbar label {
    margin: 0;
}
.media-items {
    display: grid;
    gap: 8px;
    margin: 14px 0;
}
.media-item {
    display: flex;
    align-items: center;
    border: 1px solid #e0e4d8;
    border-radius: 5px;
    min-width: 0;
    padding: 8px;
    gap: 3px;
}
.media-item.chosen {
    background: #eff2e7;
    border-color: #a9b790;
}
.media-item-select {
    min-width: 0;
    flex: 1;
    display: flex;
    align-items: center;
    text-align: left;
    gap: 8px;
    padding: 5px 0;
}
.media-item-select > span {
    min-width: 0;
}
.media-item-select strong {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 12px;
}
.media-item-select small {
    color: #7d8773;
    font-size: 10px;
}
.media-add-form {
    background: #fafaf6;
    border: 1px solid #e4e5dc;
    border-radius: 6px;
    padding: 14px;
    margin-top: 16px;
}
.media-add-form h3 {
    margin-bottom: 14px;
}
.media-add-form .media-library-actions {
    padding: 0;
    margin-bottom: 12px;
}
.media-add-form .text-button {
    margin-left: 10px;
}
.media-workspace {
    grid-column: 1 / span 2;
    display: grid;
    grid-template-columns: clamp(190px, 17vw, 240px) minmax(0, 1fr);
    gap: 18px;
    height: 100%;
    min-height: 0;
}
.library,
.editor {
    display: flex;
    flex-direction: column;
    min-height: 0;
    height: 100%;
}
.panel-heading h2 {
    overflow-wrap: anywhere;
    max-width: 100%;
    font-size: 16px;
}
.media-library-actions {
    padding: 0 14px;
}
.media-library-actions .new-item {
    width: 100%;
    margin: 0 0 8px;
}
.media-local {
    width: 100%;
    font-size: 10px;
    padding: 8px;
}
.media-file-input {
    display: none;
}
.library-search {
    margin: 14px;
    display: flex;
    align-items: center;
    gap: 7px;
    border: 1px solid #dedfd7;
    border-radius: 5px;
    padding: 0 9px;
    min-width: 0;
}
.library-search input {
    width: 100%;
    min-width: 0;
    padding: 9px 0;
    border: 0;
    background: transparent;
    font-size: 11px;
}
.item-description {
    min-width: 0;
    flex: 1;
}
.item-description strong {
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}
.library-items {
    min-height: 0;
    overflow-y: auto;
    flex: 1;
}
.media-help {
    padding: 12px;
    font-size: 11px;
    line-height: 1.7;
    color: #8b9481;
}
.media-tabs {
    margin: 12px 18px 0;
    flex: none;
}
.media-tabs button {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
}
.editor-scroll {
    min-height: 0;
}
.media-notice {
    padding: 12px;
    background: #f4f5ed;
    border: 1px solid #e0e6d5;
    border-radius: 5px;
    font-size: 11px;
    line-height: 1.7;
    margin-bottom: 15px;
}
.media-notice.error {
    background: #fff0eb;
    color: #a35f4a;
}
.media-notice button {
    margin-top: 8px;
}
.media-upload {
    display: flex;
    flex-direction: column;
    gap: 8px;
    font-size: 11px;
    margin-bottom: 18px;
}
.media-upload progress {
    width: 100%;
}
.media-pages {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
}
.media-pages > button {
    border: 1px solid #e0e4d8;
    border-radius: 5px;
    padding: 5px;
    background: #fafbf8;
    min-width: 0;
}
.media-pages > button.chosen {
    border-color: #8d9f78;
    background: #edf1e6;
}
.media-pages .pdf-page {
    height: 90px;
    pointer-events: none;
}
.media-pages span {
    display: block;
    font-size: 10px;
    margin-top: 5px;
}
.media-checkbox {
    display: flex;
    align-items: center;
    gap: 8px;
}
.media-checkbox input {
    width: 14px !important;
    margin: 0 !important;
}
.media-live-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin: 15px 0;
}
.media-live-actions label {
    width: 100%;
    margin: 0;
}
.editor-footer {
    flex: none;
}
.library-note {
    margin-top: auto;
    flex: none;
}
@media (max-width: 960px) {
    .media-workspace {
        grid-column: 1/-1;
        height: auto;
        min-height: 500px;
    }
    .library,
    .editor {
        height: auto;
        max-height: 850px;
    }
}
@media (max-width: 620px) {
    .media-workspace {
        grid-template-columns: 1fr;
    }
    .library {
        max-height: 360px;
    }
    .editor {
        min-height: 450px;
    }
    .media-pages {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}
</style>

<style scoped>
.library-search {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px;
    border: 1px solid #e3e4dc;
    border-radius: 5px;
    color: #92998a;
}
.library-search > svg {
    flex: none;
}
.library-search input {
    width: 100%;
    min-width: 0;
    border: 0;
    background: transparent;
    padding: 0;
    outline: none;
    font-size: 10px;
}
.library-item .item-description strong {
    text-overflow: ellipsis;
    overflow: hidden;
    white-space: nowrap;
}
.media-live-actions > span {
    font-size: 11px;
    color: #8b9480;
}
</style>

<style scoped>
.media-overlay-option {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 12px 0;
}
.media-overlay-option input {
    width: auto;
    margin: 0;
}
</style>
