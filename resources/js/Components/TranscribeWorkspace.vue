<script setup>
import OpenInCompanion from "./OpenInCompanion.vue";
import ProductionControls from "./ProductionControls.vue";
import { migrateBrowserKey } from "../lib/browser-storage";
import {
    computed,
    nextTick,
    onMounted,
    onBeforeUnmount,
    reactive,
    ref,
    watch,
} from "vue";
import { usePage } from "@inertiajs/vue3";
import {
    AudioLines,
    Mic,
    Square,
    Pause,
    Play,
    Plus,
    Search,
    Settings2,
    Library,
    ArrowUpRight,
    Check,
    Download,
    Save,
    Pencil,
    Trash2,
    X,
    RefreshCw,
    LogOut,
    Send,
    Eye,
    Palette,
    Pilcrow,
    Merge,
    ShieldCheck,
    Headphones,
    ChevronRight,
} from "lucide-vue-next";
import DisplayControls from "./DisplayControls.vue";
import { api } from "../lib/api";
import { createSpeechSession } from "../lib/speech-session";
import { createParagraphBuffer } from "../lib/paragraph-buffer";
import { createOutbox } from "../lib/transcript-outbox";
const props = defineProps({
    mainInput: Function,
    active: Boolean,
    branding: Object,
    logos: Array,
    busy: Boolean,
    liveSnapshot: Object,
});
const emit = defineEmits([
    "select-logo",
    "session-state",
    "open",
    "preview",
    "ready",
    "send",
    "capture-state",
]);
const user = usePage().props.user;
const prefKey = `cuepath.transcribe.preferences.${user.id}`;
migrateBrowserKey(prefKey, `.transcribe.preferences.${user.id}`);
migrateBrowserKey(
    `cuepath.transcribe.draft.${user.id}`,
    `.transcribe.draft.${user.id}`,
);
let preferences = {};
try {
    preferences = JSON.parse(localStorage.getItem(prefKey) || "{}");
} catch {}
const editorScroll = ref(null);
const sectionScroll = {};
const section = ref("capture"),
    groups = ref([]),
    selectedId = ref(preferences.groupId || ""),
    search = ref(""),
    newName = ref(""),
    creating = ref(false),
    loading = ref(true),
    pageError = ref(""),
    toast = ref(""),
    editing = ref(null),
    editText = ref(""),
    renaming = ref(false),
    groupName = ref(""),
    mutating = ref(false);
const speech = reactive({
    status: "idle",
    model: "checking",
    language: preferences.language || "en-US",
    deviceId: preferences.deviceId || (props.mainInput ? "shared-main" : "default"),
    deviceLabel: "",
    devices: [],
    error: "",
    interim: "",
    level: 0,
    groupId: null,
    hints: preferences.hints || "",
    processing: preferences.processing || "microphone",
    hintsSupported: false,
    hintsApplied: false,
});
const saving = reactive({
    pending: 0,
    saving: false,
    error: "",
    durable: true,
});
const localEntries = ref([]);
const buildingParagraph = ref(null);
const draftDurable = ref(true);
const selected = computed(() =>
    groups.value.find((g) => g.id === selectedId.value),
);
const captureGroup = computed(() =>
    groups.value.find((g) => g.id === speech.groupId),
);
const locked = computed(() =>
    ["starting", "listening", "reconnecting", "paused", "stopping"].includes(
        speech.status,
    ),
);
const listening = computed(() =>
    ["starting", "listening", "reconnecting"].includes(speech.status),
);
const statusLabel = computed(
    () =>
        ({
            idle: "Ready when you are",
            starting: "Opening audio input…",
            listening: "Listening",
            paused: "Paused",
            reconnecting: "Resuming recognition…",
            stopping: "Finishing last words…",
            error: "Capture interrupted",
        })[speech.status],
);
const filtered = computed(() =>
    groups.value.filter((g) =>
        `${g.name} ${g.entries.map((e) => e.body).join(" ")}`
            .toLowerCase()
            .includes(search.value.toLowerCase()),
    ),
);
const visibleEntries = computed(() => {
    const existing = selected.value?.entries || [];
    const known = new Set(existing.map((e) => e.id));
    return [
        ...existing,
        ...(buildingParagraph.value?.groupId === selectedId.value
            ? [buildingParagraph.value]
            : []),
        ...localEntries.value.filter(
            (e) => e.groupId === selectedId.value && !known.has(e.id),
        ),
    ].sort(
        (a, b) =>
            a.captured_at.localeCompare(b.captured_at) ||
            a.sequence - b.sequence,
    );
});
const wordCount = computed(() =>
    visibleEntries.value.reduce(
        (n, e) => n + e.body.trim().split(/\s+/).length,
        0,
    ),
);
const selectedParagraphId = ref("");
const config = ref({});
function defaultDesign() {
    return {
        layout: "full",
        background: props.branding?.background || "#172239",
        foreground: props.branding?.foreground || "#FFFFFF",
        accent: props.branding?.accent || "#B89A5A",
        logo_id: props.branding?.logo_id || null,
        font_size: 86,
    };
}
watch(
    selected,
    (group) => {
        config.value = { ...defaultDesign(), ...(group?.config || {}) };
        selectedParagraphId.value = "";
    },
    { immediate: true },
);
const paragraph = computed(
    () =>
        visibleEntries.value.find((e) => e.id === selectedParagraphId.value) ||
        visibleEntries.value[0],
);
const preview = computed(() =>
    paragraph.value
        ? {
              kind: "transcribe",
              ...config.value,
              body: paragraph.value.body,
              reference: "",
              entry_id: paragraph.value.id,
              logo_id: props.branding.logo_id,
              logo_url:
                  props.logos?.find(
                      (l) => l.id === Number(props.branding.logo_id),
                  )?.url || null,
          }
        : null,
);
const ready = computed(
    () =>
        !!paragraph.value &&
        !isPending(paragraph.value) &&
        editing.value !== paragraph.value.id &&
        !mutating.value,
);
watch(preview, (value) => emit("preview", value), {
    immediate: true,
    deep: true,
});
watch(ready, (value) => emit("ready", value), { immediate: true });
async function saveDesign() {
    if (!selected.value) return;
    mutating.value = true;
    try {
        await api(`/studio/transcribe/groups/${selectedId.value}`, "PATCH", {
            config: { ...config.value, logo_id: props.branding.logo_id },
        });
        selected.value.config = { ...config.value };
        flash("Design saved.");
    } catch (e) {
        pageError.value = e.message;
    } finally {
        mutating.value = false;
    }
}
async function publish(entry = paragraph.value, composition) {
    if (!entry || isPending(entry) || editing.value === entry.id)
        throw new Error("Save the paragraph before sending it to Live.");
    selectedParagraphId.value = entry.id;
    const result = await api(
        `/studio/transcribe/entries/${entry.id}/live`,
        "POST",
        { config: { ...config.value, logo_id: props.branding.logo_id }, composition },
    );
    if (selected.value) selected.value.config = { ...config.value };
    return result;
}
function setTransparent(value) {
    config.value = { ...config.value, transparent: value };
}
function setLayout(value) {
    config.value = { ...config.value, layout: value };
}
defineExpose({ publish, setTransparent, setLayout });
const outbox = createOutbox({
    userId: user.id,
    changed: (update) => Object.assign(saving, update),
    send: (id, entries) =>
        api(
            `/studio/transcribe/groups/${id}/entries`,
            "POST",
            { entries },
            { signal: AbortSignal.timeout(15000) },
        ),
    saved: (batch) => {
        for (const entry of batch) {
            const group = groups.value.find((g) => g.id === entry.groupId);
            if (group && !group.entries.some((e) => e.id === entry.id))
                group.entries.push(entry);
        }
        localEntries.value = localEntries.value.filter(
            (e) => !batch.some((b) => b.id === e.id),
        );
    },
});
localEntries.value = outbox.entries();
function commitParagraph(entry) {
    if (
        localEntries.value.some((e) => e.id === entry.id) ||
        groups.value.some((g) => g.entries.some((e) => e.id === entry.id))
    )
        return;
    localEntries.value.push(entry);
    outbox.add(entry);
}
const paragraphBuffer = createParagraphBuffer({
    key: `cuepath.transcribe.draft.${user.id}`,
    commit: commitParagraph,
    changed: (draft, durable) => {
        buildingParagraph.value = draft;
        draftDurable.value = durable;
    },
});
const captureUsesMain = ref(false);
const captureClientId = crypto.randomUUID();
const leasedGroupId = ref("");
const claiming = ref(false);
const remoteCapture = computed(
    () => selected.value?.capture && leasedGroupId.value !== selectedId.value,
);
const engine = createSpeechSession(
    speech,
    (entry) => paragraphBuffer.add({ ...entry, capture_id: captureClientId }),
    window,
    () => paragraphBuffer.touch(),
    {
        acquire: async () => {
            captureUsesMain.value = speech.deviceId === "shared-main";
            if (captureUsesMain.value) {
                if (!props.mainInput) throw new Error("Shared Main is disconnected. Connect Main or choose another transcription input.");
                return props.mainInput();
            }
            const stream = await navigator.mediaDevices.getUserMedia({
                video: false,
                audio: {
                    ...(speech.deviceId === "default" ? {} : { deviceId: { exact: speech.deviceId } }),
                    echoCancellation: speech.processing !== "mixer",
                    noiseSuppression: speech.processing !== "mixer",
                    autoGainControl: speech.processing !== "mixer",
                },
            });
            return {
                stream,
                release: () =>
                    stream.getTracks().forEach((track) => track.stop()),
            };
        },
    },
);
watch(
    () => speech.status,
    (value) => {
        if (["idle", "paused", "error"].includes(value))
            paragraphBuffer.flush();
    },
    { flush: "sync" },
);
const discoveringInputs = ref(false);
const deviceMessage = ref("");
const usingMain = computed(() =>
    locked.value ? captureUsesMain.value : speech.deviceId === "shared-main" && !!props.mainInput,
);
async function discoverInputs() {
    if (locked.value || claiming.value || discoveringInputs.value) return;
    discoveringInputs.value = true;
    deviceMessage.value = "";
    try {
        await engine.allowDevices();
        deviceMessage.value = speech.devices.length
            ? "Choose the microphone or mixer to use for transcription."
            : "No named inputs found. Use the system default or connect a microphone or USB mixer and refresh.";
    } catch (error) {
        deviceMessage.value = error.name === "NotAllowedError"
            ? "Microphone access was denied. Allow microphone access in your browser’s site settings, then try again."
            : error.name === "NotFoundError"
              ? "No microphone found. Connect a microphone or USB mixer and refresh."
              : "Could not list microphones. Check the device connection and browser microphone permissions, then try again.";
    } finally {
        discoveringInputs.value = false;
    }
}
let retryTimer,
    toastTimer,
    sharedTimer,
    leaseTimer,
    refreshing = false;
function flash(message) {
    toast.value = message;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => (toast.value = ""), 4000);
}
async function load() {
    loading.value = true;
    pageError.value = "";
    try {
        groups.value = await api(
            "/studio/transcribe/groups",
            "GET",
            undefined,
            {
                signal: AbortSignal.timeout(12000),
            },
        );
        if (!groups.value.some((g) => g.id === selectedId.value))
            selectedId.value = groups.value[0]?.id || "";
        await outbox.flush();
    } catch (e) {
        pageError.value = e.message;
    } finally {
        loading.value = false;
    }
}
async function refreshShared() {
    if (refreshing || (!props.active && !locked.value)) return;
    refreshing = true;
    try {
        const fresh = await api("/studio/transcribe/groups", "GET", undefined, {
            signal: AbortSignal.timeout(10000),
        });
        const existing = new Map(groups.value.map((g) => [g.id, g]));
        groups.value = fresh.map((g) => {
            const previous = existing.get(g.id);
            if (!previous) return g;
            previous.entries = g.entries;
            previous.capture = g.capture;
            previous.name = g.name;
            return previous;
        });
        if (!groups.value.some((g) => g.id === selectedId.value))
            selectedId.value = groups.value[0]?.id || "";
    } catch (e) {
        if ([401, 403].includes(e.status)) {
            engine.stop();
            pageError.value =
                "Your workspace access has ended. Pending text remains on this device.";
        }
    } finally {
        refreshing = false;
    }
}
async function renewCapture() {
    if (!leasedGroupId.value) return;
    try {
        await api(
            `/studio/transcribe/groups/${leasedGroupId.value}/capture`,
            "POST",
            { client_id: captureClientId },
        );
    } catch (e) {
        if ([401, 403, 404, 409].includes(e.status)) {
            engine.stop();
            pageError.value = e.message;
        }
    }
}
function releaseCapture() {
    const id = leasedGroupId.value;
    leasedGroupId.value = "";
    if (id)
        api(`/studio/transcribe/groups/${id}/capture`, "DELETE", {
            client_id: captureClientId,
        }).catch(() => {});
}
watch(
    () => speech.status,
    (value) => {
        if (
            ["idle", "error"].includes(value) &&
            leasedGroupId.value &&
            !claiming.value
        )
            releaseCapture();
    },
);
watch(
    () => props.active,
    (active) => {
        if (active) void refreshShared();
    },
);
async function create() {
    if (!newName.value.trim() || creating.value || loading.value) return;
    creating.value = true;
    pageError.value = "";
    try {
        const group = await api("/studio/transcribe/groups", "POST", {
            name: newName.value.trim(),
        });
        groups.value.unshift(group);
        selectedId.value = group.id;
        newName.value = "";
        flash("Group created.");
    } catch (e) {
        pageError.value = e.message;
    } finally {
        creating.value = false;
    }
}
async function rename() {
    if (!groupName.value.trim()) return;
    mutating.value = true;
    try {
        await api(`/studio/transcribe/groups/${selectedId.value}`, "PATCH", {
            name: groupName.value.trim(),
        });
        selected.value.name = groupName.value.trim();
        renaming.value = false;
        flash("Group renamed.");
    } catch (e) {
        pageError.value = e.message;
    } finally {
        mutating.value = false;
    }
}
async function removeGroup() {
    if (
        !selected.value ||
        (locked.value && selectedId.value === speech.groupId) ||
        localEntries.value.some((e) => e.groupId === selectedId.value)
    )
        return;
    if (
        !confirm(
            `Delete “${selected.value.name}” and its transcript? This cannot be undone.`,
        )
    )
        return;
    mutating.value = true;
    try {
        await api(`/studio/transcribe/groups/${selectedId.value}`, "DELETE");
        groups.value = groups.value.filter((g) => g.id !== selectedId.value);
        selectedId.value = groups.value[0]?.id || "";
    } catch (e) {
        pageError.value = e.message;
    } finally {
        mutating.value = false;
    }
}
function isPending(entry) {
    return (
        buildingParagraph.value?.id === entry.id ||
        localEntries.value.some((e) => e.id === entry.id)
    );
}
async function saveEdit(entry) {
    mutating.value = true;
    try {
        await api(`/studio/transcribe/entries/${entry.id}`, "PATCH", {
            body: editText.value.trim(),
        });
        entry.body = editText.value.trim();
        editing.value = null;
        flash("Paragraph saved.");
    } catch (e) {
        pageError.value = e.message;
    } finally {
        mutating.value = false;
    }
}
async function mergeEntry(entry, index) {
    const previous = visibleEntries.value[index - 1];
    if (!previous || isPending(previous) || isPending(entry)) return;
    mutating.value = true;
    try {
        const merged = await api(
            `/studio/transcribe/entries/${entry.id}/merge`,
            "POST",
            { previous_id: previous.id },
        );
        selected.value.entries = selected.value.entries
            .filter((e) => e.id !== entry.id)
            .map((e) => (e.id === previous.id ? merged : e));
        selectedParagraphId.value = previous.id;
        flash("Paragraphs merged.");
    } catch (e) {
        pageError.value = e.message;
    } finally {
        mutating.value = false;
    }
}
async function removeEntry(entry) {
    if (!confirm("Delete this paragraph?")) return;
    mutating.value = true;
    try {
        await api(`/studio/transcribe/entries/${entry.id}`, "DELETE");
        selected.value.entries = selected.value.entries.filter(
            (e) => e.id !== entry.id,
        );
    } catch (e) {
        pageError.value = e.message;
    } finally {
        mutating.value = false;
    }
}
function download(pendingOnly = false) {
    const entries = pendingOnly
        ? [
              ...outbox.entries(),
              ...(buildingParagraph.value ? [buildingParagraph.value] : []),
          ]
        : visibleEntries.value;
    const title = pendingOnly
        ? "Unsaved transcript recovery"
        : selected.value?.name || "Transcript";
    const content = title + "\n\n" + entries.map((e) => e.body).join("\n\n");
    const url = URL.createObjectURL(
        new Blob([content], { type: "text/plain;charset=utf-8" }),
    );
    const link = document.createElement("a");
    link.href = url;
    link.download = title.replace(/[^a-z0-9 _-]/gi, "").slice(0, 100) + ".txt";
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
async function start() {
    if (creating.value || loading.value || claiming.value || discoveringInputs.value) return;
    const id = locked.value ? speech.groupId : selectedId.value;
    if (!id) return;
    claiming.value = true;
    pageError.value = "";
    try {
        await api(`/studio/transcribe/groups/${id}/capture`, "POST", {
            client_id: captureClientId,
        });
        leasedGroupId.value = id;
        await engine.start(id);
        if (["idle", "error"].includes(speech.status)) releaseCapture();
        void refreshShared();
    } catch (e) {
        pageError.value = e.message;
    } finally {
        claiming.value = false;
    }
}
function leave(event) {
    if (locked.value || saving.pending) {
        event.preventDefault();
        event.returnValue = "";
    }
}
function retry() {
    void outbox.flush();
}
watch(
    [
        selectedId,
        () => speech.language,
        () => speech.deviceId,
        () => speech.hints,
        () => speech.processing,
    ],
    () => {
        try {
            localStorage.setItem(
                prefKey,
                JSON.stringify({
                    groupId: selectedId.value,
                    language: speech.language,
                    deviceId: speech.deviceId,
                    hints: speech.hints,
                    processing: speech.processing,
                }),
            );
        } catch {}
    },
);
watch(
    () => speech.status,
    (value) => emit("capture-state", value),
    { immediate: true },
);
watch(
    [locked, () => saving.pending],
    () => emit("session-state", locked.value || saving.pending > 0),
    { immediate: true },
);
watch(section, (next, previous) => {
    if (next === "settings" && !discoveringInputs.value) void engine.devices().catch(() => {});
    sectionScroll[previous] = editorScroll.value?.scrollTop || 0;
    nextTick(() => {
        if (editorScroll.value)
            editorScroll.value.scrollTop = sectionScroll[next] || 0;
    });
});
watch(selectedId, () => {
    editing.value = null;
    renaming.value = false;
});
onMounted(async () => {
    await load();
    paragraphBuffer.recover();
    void engine.check();
    retryTimer = setInterval(retry, 30000);
    sharedTimer = setInterval(refreshShared, 3000);
    leaseTimer = setInterval(renewCapture, 15000);
    window.addEventListener("online", retry);
    window.addEventListener("beforeunload", leave);
});
onBeforeUnmount(() => {
    paragraphBuffer.dispose();
    engine.dispose();
    clearInterval(retryTimer);
    clearInterval(sharedTimer);
    clearInterval(leaseTimer);
    releaseCapture();
    clearTimeout(toastTimer);
    window.removeEventListener("online", retry);
    window.removeEventListener("beforeunload", leave);
});
</script>
<template>
    <section class="transcribe-module">
        <div
            v-if="speech.error"
            class="notice error global-notice"
            role="alert"
        >
            {{ speech.error
            }}<button class="text-button" @click="section = 'settings'">
                Audio setup<ArrowUpRight :size="14" />
            </button>
        </div>
        <div
            v-if="
                saving.error ||
                (!saving.durable && saving.pending) ||
                (!draftDurable && buildingParagraph)
            "
            class="notice warning global-notice"
            role="alert"
        >
            <span>{{
                saving.error ||
                "Browser recovery storage is unavailable. Keep this page open until all text is saved."
            }}</span><button class="text-button" @click="retry">
                <RefreshCw :size="14" />Retry save</button
            ><button class="text-button" @click="download(true)">
                <Download :size="14" />Download pending text
            </button>
        </div>
        <div v-if="pageError" class="notice error global-notice" role="alert">
            {{ pageError
            }}<button class="text-button" @click="load">Retry</button
            ><button
                class="icon-button"
                aria-label="Dismiss error"
                @click="pageError = ''"
            >
                <X :size="16" />
            </button>
        </div>
        <div class="workspace-body">
            <aside class="library-panel panel">
                <OpenInCompanion />
                <div class="library-heading">
                    <p class="eyebrow">YOUR COLLECTION</p>
                    <h2>
                        Transcript groups <span>{{ groups.length }}</span>
                    </h2>
                </div>
                <form class="new-group" @submit.prevent="create">
                    <label class="sr-only" for="new-name">New group name</label
                    ><input
                        id="new-name"
                        v-model="newName"
                        placeholder="Name a new group…"
                        maxlength="160"
                        required
                    /><button
                        class="icon-button"
                        aria-label="Create group"
                        :disabled="loading || creating || !newName.trim()"
                    >
                        <Plus :size="19" />
                    </button>
                </form>
                <label class="search-box"
                    ><Search :size="15" /><input
                        v-model="search"
                        type="search"
                        placeholder="Search groups or words…"
                        aria-label="Search groups or words"
                /></label>
                <div class="group-list">
                    <p v-if="loading" class="hint">Loading your collection…</p>
                    <p v-else-if="!filtered.length" class="empty-hint">
                        {{
                            groups.length
                                ? "No matching groups."
                                : "Create your first group to get started."
                        }}
                    </p>
                    <button
                        v-for="group in filtered"
                        :key="group.id"
                        class="group-item"
                        :class="{ selected: selectedId === group.id }"
                        @click="
                            selectedId = group.id;
                            section =
                                section === 'settings' ? 'capture' : section;
                        "
                    >
                        <span class="group-icon"><AudioLines :size="18" /></span
                        ><span class="group-info"
                            ><strong>{{ group.name }}</strong
                            ><small
                                >{{ group.entries.length }} paragraphs<span
                                    v-if="locked && speech.groupId === group.id"
                                >
                                    · capturing</span
                                ><span v-else-if="group.capture">
                                    ·
                                    {{ group.capture.name }} transcribing</span
                                ></small
                            ></span
                        ><ChevronRight :size="15" />
                    </button>
                </div>
                <div class="library-foot">
                    <ShieldCheck :size="15" />Audio stays on your device.
                </div>
            </aside>
            <section class="content-panel panel">
                <ProductionControls />
                <header class="content-heading">
                    <div>
                        <p class="eyebrow">
                            {{
                                section === "capture"
                                    ? "LISTEN. CAPTURE. RETURN."
                                    : "YOUR SAVED WORDS"
                            }}
                        </p>
                        <h1>
                            {{ selected?.name || "A space for spoken words." }}
                        </h1>
                    </div>
                    <div v-if="selected" class="button-row">
                        <button
                            v-if="!locked"
                            class="icon-button"
                            aria-label="Start capture"
                            title="Start listening"
                            :disabled="
                                speech.model !== 'available' ||
                                claiming ||
                                (!locked && remoteCapture) ||
                                loading ||
                                creating
                            "
                            @click="start"
                        >
                            <Mic :size="17" />
                        </button>
                        <button
                            class="icon-button"
                            aria-label="Rename group"
                            @click="
                                groupName = selected.name;
                                renaming = true;
                            "
                        >
                            <Pencil :size="17" /></button
                        ><button
                            class="secondary small"
                            :disabled="!visibleEntries.length"
                            @click="download()"
                        >
                            <Download :size="15" />Export text
                        </button>
                    </div>
                </header>

                <section
                    v-if="
                        locked ||
                        saving.pending ||
                        speech.error ||
                        buildingParagraph
                    "
                    class="session-bar"
                    :class="{ running: listening }"
                    aria-label="Capture controls"
                >
                    <div class="session-status">
                        <span
                            class="status-dot"
                            :class="{ pulse: listening }"
                        ></span
                        ><strong role="status">{{ statusLabel }}</strong
                        ><span
                            v-if="locked && captureGroup"
                            class="session-group"
                            >{{ captureGroup.name }}</span
                        ><span v-else class="session-group"
                            >On-device speech recognition</span
                        >
                    </div>
                    <div class="session-actions">
                        <button
                            v-if="buildingParagraph"
                            class="secondary small"
                            @click="paragraphBuffer.flush()"
                        >
                            <Pilcrow :size="14" />New paragraph
                        </button>

                        <span
                            v-if="listening"
                            class="mini-meter"
                            aria-label="Microphone level"
                            ><i :style="{ width: speech.level + '%' }"></i
                        ></span>
                        <span class="save-status">{{
                            buildingParagraph
                                ? draftDurable
                                    ? "Building paragraph · saved on this device"
                                    : "Building paragraph · not yet saved"
                                : saving.saving
                                  ? "Saving…"
                                  : saving.pending
                                    ? `${saving.pending} waiting to save`
                                    : "All text saved"
                        }}</span>
                        <button
                            v-if="listening"
                            class="secondary small"
                            @click="engine.pause()"
                        >
                            <Pause :size="14" />Pause
                        </button>
                        <button
                            v-else-if="speech.status === 'paused'"
                            class="primary small"
                            :disabled="
                                speech.model !== 'available' ||
                                claiming ||
                                (!locked && remoteCapture) ||
                                creating ||
                                loading ||
                                !selected ||
                                speech.status === 'stopping'
                            "
                            @click="start"
                        >
                            <Play :size="14" />{{
                                speech.status === "paused"
                                    ? "Resume"
                                    : "Start capture"
                            }}
                        </button>
                        <button
                            v-if="locked"
                            class="secondary small"
                            :disabled="speech.status === 'stopping'"
                            @click="engine.stop()"
                        >
                            <Square :size="13" />Stop
                        </button>
                    </div>
                </section>

                <nav
                    class="editor-tabs transcribe-editor-tabs"
                    aria-label="Transcribe settings"
                >
                    <button
                        :class="{ active: section === 'capture' }"
                        @click="section = 'capture'"
                    >
                        <Mic :size="16" />Capture</button
                    ><button
                        :class="{ active: section === 'library' }"
                        @click="section = 'library'"
                    >
                        <Library :size="16" />Library
                    </button>
                    <button
                        :class="{ active: section === 'settings' }"
                        @click="section = 'settings'"
                    >
                        <Settings2 :size="16" />Audio setup
                    </button>
                </nav>
                <DisplayControls
                    @select-logo="emit('select-logo', $event)"
                    :layout-controls="false"
                    v-model="config"
                    :branding="props.branding"
                    :logos="props.logos"
                    :disabled="mutating || !selected"
                />
                <div ref="editorScroll" class="transcribe-editor-scroll">
                    <p
                        v-if="
                            speech.model === 'unsupported' &&
                            section !== 'settings'
                        "
                        class="notice warning browser-support"
                        role="status"
                    >
                        Local transcription is unavailable in this browser. Use
                        Chrome to listen; you can still edit, preview and send
                        saved paragraphs live here.
                    </p>
                    <div v-if="section === 'settings'" class="settings-content">
                        <div class="setup-intro">
                            <span class="setup-number">01</span>
                            <div>
                                <h3>Choose your audio input</h3>
                                <p>
                                    Connect a microphone or mixer before
                                    capture. The input is locked while a session
                                    is running or paused.
                                </p>
                            </div>
                        </div>
                        <p
                            v-if="usingMain"
                            class="hint"
                        >
                            Audio source: shared Main input (before audience mute).
                            Stopping transcription does not stop Main.
                        </p>
                        <div>
                            <label>Audio input<select aria-label="Audio input" v-model="speech.deviceId" :disabled="locked || claiming || discoveringInputs">
                                <option value="default">System default microphone</option>
                                <option v-if="mainInput || speech.deviceId === 'shared-main'" value="shared-main" :disabled="!mainInput">
                                    {{ mainInput ? "Shared Main input" : "Shared Main (disconnected)" }}
                                </option>
                                <option v-if="!['default','shared-main'].includes(speech.deviceId) && !speech.devices.some(device => device.deviceId === speech.deviceId)" :value="speech.deviceId">Previously selected input · refresh to check availability</option>
                                <option v-for="(device, index) in speech.devices" :key="device.deviceId" :value="device.deviceId">
                                    {{ device.label || `Audio input ${index + 1}` }}
                                </option>
                            </select></label>
                            <button class="text-button" :disabled="locked || claiming || discoveringInputs" @click="discoverInputs">
                                <RefreshCw :size="14" />{{ discoveringInputs ? "Checking microphones…" : "Allow microphone and refresh inputs" }}
                            </button>
                            <p class="hint" role="status">{{ deviceMessage || "Allow access to list connected microphones and mixers. Transcription starts when you choose Start listening." }}</p>
                        </div>
                        <label
                            >Audio processing<select
                                v-model="speech.processing"
                                :disabled="locked || usingMain"
                            >
                                <option value="microphone">
                                    Microphone · reduce room noise
                                </option>
                                <option value="mixer">
                                    Direct mixer / USB interface
                                </option>
                            </select></label
                        >
                        <p class="hint">
                            For the MacBook or a room microphone, choose
                            Microphone to reduce room noise. Use Direct mixer
                            only for a clean feed from your mixer or interface.
                            Keep the speaker close to the microphone and avoid
                            playing other audio near it.
                        </p>
                        <div class="setup-intro">
                            <span class="setup-number">02</span>
                            <div>
                                <h3>Prepare your browser</h3>
                                <p>
                                    Recognition runs on your device. Choose your language and install its recognition pack once.
                                </p>
                            </div>
                        </div>
                        <div class="model-card">
                            <div class="model-heading">
                                <strong>Local speech recognition</strong
                                ><span
                                    class="badge"
                                    :class="{
                                        ready: speech.model === 'available',
                                    }"
                                    >{{
                                        speech.model === "available"
                                            ? "Ready"
                                            : speech.model
                                    }}</span
                                >
                            </div>
                            <label
                                >Language<select
                                    v-model="speech.language"
                                    :disabled="
                                        locked || speech.model === 'downloading'
                                    "
                                    @change="engine.check()"
                                >
                                    <option value="en-US">
                                        English (United States)
                                    </option>
                                    <option value="en-GB">
                                        English (United Kingdom)
                                    </option>
                                </select></label
                            >
                            <p
                                v-if="speech.model === 'unsupported'"
                                class="notice warning"
                            >
                                Local transcription is unavailable in this
                                browser. Open this workspace in Chrome to
                                listen. You can still edit, preview and send
                                saved paragraphs live here.
                            </p>
                            <p
                                v-else-if="speech.model === 'unavailable'"
                                class="hint"
                            >
                                This language is unavailable locally in your
                                browser. Try another English language option.
                            </p>
                            <p
                                v-else-if="speech.model === 'available'"
                                class="hint"
                            >
                                The language pack is installed. You can capture
                                without sending audio to a speech service.
                            </p>
                            <p v-else class="hint">
                                A language pack needs an internet connection to
                                download. Leave this screen open while it
                                finishes.
                            </p>
                            <div class="button-row">
                                <button
                                    v-if="
                                        speech.model !== 'available' &&
                                        speech.model !== 'unsupported'
                                    "
                                    class="primary"
                                    :disabled="
                                        locked ||
                                        ['checking', 'downloading'].includes(
                                            speech.model,
                                        )
                                    "
                                    @click="engine.install()"
                                >
                                    <Download :size="16" />{{
                                        speech.model === "downloading"
                                            ? "Downloading…"
                                            : "Download language pack"
                                    }}</button
                                ><button
                                    class="secondary"
                                    :disabled="
                                        locked || speech.model === 'downloading'
                                    "
                                    @click="engine.check()"
                                >
                                    <RefreshCw :size="15" />Check again
                                </button>
                            </div>
                        </div>
                        <label
                            >Names and vocabulary hints<textarea
                                v-model="speech.hints"
                                :disabled="locked"
                                maxlength="5000"
                                rows="4"
                                placeholder="Organisation name&#10;Speaker name"
                                aria-label="Names and vocabulary hints"
                            ></textarea>
                        </label>
                        <p class="hint">
                            Optional: one name or phrase per line, up to 50.
                            Applied only when the browser supports vocabulary
                            hints. Stop capture before changing these settings.
                        </p>
                        <p class="hint">
                            Use the closest matching English language pack and a
                            clear microphone or direct mixer feed. A
                            dictation-quality local pack is requested where
                            available; names and references still need review.
                        </p>
                        <div class="privacy-note">
                            <ShieldCheck :size="22" />
                            <div>
                                <h3>Only text is saved</h3>
                                <p>
                                    Confirmed words are stored with your group.
                                    Pending text is kept temporarily in this
                                    browser until the server acknowledges it.
                                    Audio is neither recorded nor uploaded by
                                    Transcribe.
                                </p>
                            </div>
                        </div>
                        <p class="hint">
                            Capture continues when you switch sections here.
                            Closing this page, putting the computer to sleep or
                            browser suspension can interrupt it.
                        </p>
                    </div>

                    <form
                        v-if="renaming"
                        class="rename-form"
                        @submit.prevent="rename"
                    >
                        <label
                            >Group name<input
                                v-model="groupName"
                                maxlength="160"
                                required /></label
                        ><button class="primary small" :disabled="mutating">
                            Save</button
                        ><button
                            type="button"
                            class="text-button"
                            @click="renaming = false"
                        >
                            Cancel
                        </button>
                    </form>
                    <p v-if="remoteCapture" class="notice" role="status">
                        {{ selected.capture.name }} is transcribing into this
                        group. Saved paragraphs update automatically. Choose
                        another group to start your own capture.
                    </p>
                    <div
                        v-show="!['design', 'settings'].includes(section)"
                        class="transcript-toolbar"
                    >
                        <span
                            >Captured: {{ visibleEntries.length }} paragraphs
                            <span class="divider">·</span>
                            {{ wordCount }} words</span
                        ><span>{{
                            section === "library"
                                ? "Select a paragraph to review"
                                : "Confirmed words save automatically"
                        }}</span>
                    </div>
                    <div
                        v-if="
                            !selected &&
                            !['settings', 'design'].includes(section)
                        "
                        class="welcome-empty"
                    >
                        <div class="empty-art">
                            <AudioLines :size="52" :stroke-width="1" />
                        </div>
                        <p class="eyebrow">EVERY WORD HAS A PLACE</p>
                        <h2>Start with a group.</h2>
                        <p>
                            Give your session a name in the collection,<br />prepare
                            your audio, and press Start capture.
                        </p>
                        <button class="secondary" @click="section = 'settings'">
                            Prepare audio<ArrowUpRight :size="16" />
                        </button>
                    </div>
                    <div
                        v-else
                        v-show="!['design', 'settings'].includes(section)"
                        class="transcript-scroll"
                    >
                        <div
                            v-if="section === 'capture'"
                            class="capture-card"
                            :class="{
                                capturing:
                                    listening && speech.groupId === selectedId,
                            }"
                        >
                            <button
                                class="capture-symbol listen-button"
                                :aria-label="
                                    listening
                                        ? 'Pause listening'
                                        : 'Start listening'
                                "
                                :title="
                                    listening
                                        ? 'Pause listening'
                                        : 'Start listening'
                                "
                                :disabled="
                                    speech.model !== 'available' ||
                                    claiming ||
                                    (!locked && remoteCapture) ||
                                    creating ||
                                    loading ||
                                    speech.status === 'stopping'
                                "
                                @click="listening ? engine.pause() : start()"
                            >
                                <Pause v-if="listening" :size="22" /><Mic
                                    v-else
                                    :size="22"
                                />
                            </button>
                            <div>
                                <strong>{{
                                    locked
                                        ? `Capturing into ${captureGroup?.name || "your group"}`
                                        : "Ready to listen"
                                }}</strong>
                                <p>
                                    {{
                                        locked
                                            ? "Move around the app. Capture stays with this session."
                                            : "Short pauses stay in the same paragraph. An eight-second pause, Pause/Stop or New paragraph finishes it."
                                    }}
                                </p>
                            </div>
                            <button
                                v-if="speech.model !== 'available'"
                                class="text-button"
                                @click="section = 'settings'"
                            >
                                Set up audio<ArrowUpRight :size="15" />
                            </button>
                        </div>
                        <div
                            v-if="!visibleEntries.length"
                            class="transcript-empty"
                        >
                            <p>
                                {{
                                    listening && speech.groupId === selectedId
                                        ? "Listening for your first words…"
                                        : "No words captured yet."
                                }}
                            </p>
                            <small
                                >You can edit each paragraph after it is
                                saved.</small
                            >
                        </div>
                        <article
                            v-for="(entry, index) in visibleEntries"
                            :key="entry.id"
                            class="transcript-entry"
                            :class="{
                                pending: isPending(entry),
                                selected: paragraph?.id === entry.id,
                            }"
                        >
                            <div class="entry-meta">
                                <span class="entry-number">{{
                                    String(index + 1).padStart(2, "0")
                                }}</span><time>{{
                                    new Date(
                                        entry.captured_at,
                                    ).toLocaleTimeString([], {
                                        hour: "2-digit",
                                        minute: "2-digit",
                                    })
                                }}</time
                                ><span
                                    v-if="isPending(entry)"
                                    class="pending-label"
                                >
                                    {{
                                        buildingParagraph?.id === entry.id
                                            ? "Building paragraph"
                                            : "Waiting to save"
                                    }}</span
                                >
                                <div class="entry-actions">
                                    <button
                                        v-if="index > 0"
                                        class="icon-button"
                                        aria-label="Merge with previous paragraph"
                                        title="Merge with previous paragraph"
                                        :disabled="
                                            isPending(entry) ||
                                            isPending(
                                                visibleEntries[index - 1],
                                            ) ||
                                            mutating ||
                                            !!editing
                                        "
                                        @click="mergeEntry(entry, index)"
                                    >
                                        <Merge :size="15" />
                                    </button>
                                    <span
                                        v-if="
                                            props.liveSnapshot?.kind ===
                                                'transcribe' &&
                                            props.liveSnapshot.entry_id ===
                                                entry.id
                                        "
                                        class="row-live"
                                        aria-label="Live"
                                    ></span>
                                    <button
                                        class="icon-button"
                                        aria-label="Preview paragraph"
                                        title="Preview paragraph"
                                        @click="selectedParagraphId = entry.id"
                                    >
                                        <Eye :size="15" />
                                    </button>
                                    <button
                                        class="icon-button"
                                        aria-label="Send paragraph to Live"
                                        title="Send paragraph to Live"
                                        :disabled="
                                            isPending(entry) ||
                                            mutating ||
                                            props.busy ||
                                            editing === entry.id
                                        "
                                        @click="emit('send', entry)"
                                    >
                                        <Send :size="15" />
                                    </button>
                                    <button
                                        class="icon-button"
                                        aria-label="Edit paragraph"
                                        :disabled="isPending(entry) || mutating"
                                        @click="
                                            editing = entry.id;
                                            editText = entry.body;
                                        "
                                    >
                                        <Pencil :size="15" /></button
                                    ><button
                                        class="icon-button danger"
                                        aria-label="Delete paragraph"
                                        :disabled="isPending(entry) || mutating"
                                        @click="removeEntry(entry)"
                                    >
                                        <Trash2 :size="15" />
                                    </button>
                                </div>
                            </div>
                            <form
                                v-if="editing === entry.id"
                                @submit.prevent="saveEdit(entry)"
                            >
                                <textarea
                                    v-model="editText"
                                    aria-label="Paragraph text"
                                    rows="5"
                                    maxlength="20000"
                                    required
                                ></textarea>
                                <div class="button-row">
                                    <button
                                        class="primary small"
                                        :disabled="mutating || !editText.trim()"
                                    >
                                        Save paragraph</button
                                    ><button
                                        class="text-button"
                                        type="button"
                                        @click="editing = null"
                                    >
                                        Cancel
                                    </button>
                                </div>
                            </form>
                            <button
                                v-else
                                class="paragraph-preview"
                                @click="selectedParagraphId = entry.id"
                            >
                                {{ entry.body }}
                            </button>
                        </article>
                        <div
                            v-if="
                                speech.interim && speech.groupId === selectedId
                            "
                            class="interim"
                        >
                            <span class="status-dot pulse"></span>
                            <p>{{ speech.interim }}</p>
                            <small>Provisional · may change · not saved</small>
                        </div>
                    </div>
                </div>
                <footer class="content-footer">
                    <button
                        v-if="
                            selected &&
                            JSON.stringify(config) !==
                                JSON.stringify({
                                    ...defaultDesign(),
                                    ...(selected.config || {}),
                                })
                        "
                        class="secondary small"
                        :disabled="!selected || mutating"
                        @click="saveDesign"
                    >
                        <Save :size="15" />Save appearance
                    </button>
                    <span v-if="toast" class="inline-status" role="status"
                        ><Check :size="13" />{{ toast }}</span
                    >
                    <span v-else
                        ><ShieldCheck :size="14" /> Local recognition ·
                        {{ speech.language }}</span
                    ><button
                        v-if="selected"
                        class="text-button danger"
                        :disabled="
                            mutating ||
                            (locked && selectedId === speech.groupId) ||
                            localEntries.some((e) => e.groupId === selectedId)
                        "
                        @click="removeGroup"
                    >
                        <Trash2 :size="14" />Delete group
                    </button>
                </footer>
            </section>
            <aside class="notes-rail">
                <p class="eyebrow">A LITTLE SPACE TO LISTEN</p>
                <h2>Stay in<br />the moment<span>.</span></h2>
                <p>Let the words arrive.<br />You can refine them later.</p>
                <div class="rail-rule"></div>
                <div class="rail-tip">
                    <span>01</span>
                    <p>
                        Use a close microphone or a direct mixer input for
                        clearer words.
                    </p>
                </div>
                <div class="rail-tip">
                    <span>02</span>
                    <p>Pause whenever you need. Resume into the same group.</p>
                </div>
                <div class="rail-tip">
                    <span>03</span>
                    <p>Review names and Scripture references before sharing.</p>
                </div>
                <div v-if="speech.deviceLabel" class="input-label">
                    <Headphones :size="17" />
                    <p>
                        Current input<strong>{{ speech.deviceLabel }}</strong>
                    </p>
                </div>
            </aside>
        </div>
    </section>
</template>

<style scoped src="../../css/transcribe.css"></style>
