<script setup>
import OpenInCompanion from "./OpenInCompanion.vue";
import ProductionControls from "./ProductionControls.vue";
import CuePathGlyph from "./CuePathGlyph.vue";
import { ref, computed, watch, onMounted, onBeforeUnmount } from "vue";
import {
    Bookmark,
    Plus,
    Search,
    Save,
    Pencil,
    Trash2,
    ChevronUp,
    ChevronDown,
    Play,
    Pause,
    Square,
    Send,
} from "lucide-vue-next";
import ContentLibraryEditor from "./ContentLibraryEditor.vue";
import { api } from "../lib/api";
import { tickerDefaults, measureTicker, tickerPlaybackFields, tickerFinished } from "../lib/ticker";
const props = defineProps({
    initialGroup: String,
    active: Boolean,
    live: Object,
    busy: Boolean,
    clockOffset: Number,
    memory: { type: Object, default: () => ({}) },
});
const emit = defineEmits(["preview", "ready", "live", "select"]);
const clone = (value) => JSON.parse(JSON.stringify(value));
const blank = () => ({
    id: null,
    name: "",
    messages: [],
    config: { ...tickerDefaults },
});
const draft = ref(clone(props.memory.draft || blank())),
    baseline = ref(props.memory.baseline || JSON.stringify(draft.value));
const editing = ref(
    !draft.value.id || JSON.stringify(draft.value) !== baseline.value,
);
props.memory.editor ||= {};
props.memory.bookmarks ||= [];
const contentEditor = ref(null),
    editorSession = ref({ saving: false });
const libraryView = computed({
    get: () => props.memory.view || "all",
    set: (value) => (props.memory.view = value),
});
function openEditor(group = null) {
    if (contentEditor.value?.open(group)) libraryView.value = "editor";
}
function contentSaved(group) {
    libraryView.value = "all";
    groups.value = [
        group,
        ...groups.value.filter((saved) => saved.id !== group.id),
    ];
}
function toggleBookmark(id) {
    props.memory.bookmarks = props.memory.bookmarks.includes(id)
        ? props.memory.bookmarks.filter((value) => value !== id)
        : [...props.memory.bookmarks, id];
}
const groups = ref([]),
    query = ref(""),
    tab = ref("messages"),
    working = ref(false),
    error = ref(""),
    refreshError = ref(""),
    notice = ref(""),
    previewPlaying = ref(false),
    previewAnchor = ref(Date.now()),
    now = ref(Date.now());
let timer,
    clock,
    loading = false;
const dirty = computed(() => JSON.stringify(draft.value) !== baseline.value);
const valid = computed(
    () =>
        !!draft.value.name.trim() &&
        draft.value.messages.every((message) => !!message.body.trim()),
);
const ready = computed(
    () =>
        valid.value &&
        !!draft.value.id &&
        !dirty.value &&
        draft.value.messages.length > 0 &&
        !working.value,
);
const filtered = computed(() =>
    groups.value.filter(
        (group) =>
            (libraryView.value !== "bookmarked" ||
                props.memory.bookmarks.includes(group.id)) &&
            `${group.name} ${group.messages.map((message) => message.body).join(" ")}`
                .toLowerCase()
                .includes(query.value.toLowerCase()),
    ),
);
const ticker = computed(() => props.live?.ticker);
const tickerPlaying = computed(
    () =>
        ticker.value?.playing &&
        !tickerFinished(ticker.value, now.value + (props.clockOffset || 0)),
);
const preview = computed(() =>
    draft.value.messages.some((message) => message.body.trim())
        ? {
              group_id: draft.value.id,
              name: draft.value.name,
              messages: draft.value.messages,
              config: draft.value.config,
              text_width: measureTicker(draft.value),
              offset: 0,
              anchor_at: previewAnchor.value,
              playing: previewPlaying.value,
              preview_static: !previewPlaying.value,
              playback_id: "preview",
          }
        : null,
);
watch(preview, (value) => emit("preview", value), {
    deep: true,
    immediate: true,
});
watch(ready, (value) => emit("ready", value), { immediate: true });
watch(
    draft,
    () => {
        props.memory.draft = clone(draft.value);
        previewAnchor.value = Date.now();
    },
    { deep: true },
);
watch(baseline, (value) => (props.memory.baseline = value));
watch(
    () => ticker.value?.playback_id,
    () => {
        previewPlaying.value = false;
    },
);
watch(
    () => props.active,
    (active) => {
        if (active) void load();
        else previewPlaying.value = false;
    },
);
function setDraft(group) {
    editing.value = false;
    draft.value = group
        ? clone({
              id: group.id,
              name: group.name,
              messages: group.messages,
              config: group.config,
              revision: group.revision,
          })
        : blank();
    baseline.value = JSON.stringify(draft.value);
    error.value = "";
    notice.value = "";
    previewPlaying.value = false;
}
function canLeave() {
    return !dirty.value || confirm("Discard unsaved ticker changes?");
}
function newGroup() {
    openEditor();
}
function choose(group) {
    if (group.id !== draft.value.id && !canLeave()) return;
    if (
        group.id === draft.value.id &&
        dirty.value &&
        !confirm("Reload this group and discard your unsaved changes?")
    )
        return;
    setDraft(group);
    emit("select");
}
function addMessage() {
    if (draft.value.messages.length < 50)
        draft.value.messages.push({ id: crypto.randomUUID(), body: "" });
}
function move(index, delta) {
    const target = index + delta;
    if (target < 0 || target >= draft.value.messages.length) return;
    const [message] = draft.value.messages.splice(index, 1);
    draft.value.messages.splice(target, 0, message);
}
let pendingGroup = props.initialGroup;
async function load() {
    if (loading || working.value) return;
    loading = true;
    try {
        groups.value = await api("/studio/ticker/groups", "GET", undefined, {
            signal: AbortSignal.timeout(10000),
        });
        refreshError.value = "";
        if (pendingGroup) {
            const group = groups.value.find(entry => entry.id === pendingGroup);
            pendingGroup = null;
            if (group && (!dirty.value || group.id !== draft.value.id)) choose(group);
        }
        if (!dirty.value && draft.value.id) {
            const saved = groups.value.find(
                (group) => group.id === draft.value.id,
            );
            if (!saved) setDraft();
        }
    } catch (e) {
        refreshError.value = ["TimeoutError","AbortError"].includes(e.name) || /timed out/i.test(e.message)
            ? "Couldn’t refresh ticker groups. Retrying…"
            : e.message;
    } finally {
        loading = false;
    }
}
async function save() {
    if (!valid.value || !draft.value.id) return;
    working.value = true;
    error.value = "";
    try {
        const group = await api(
            draft.value.id
                ? `/studio/ticker/groups/${draft.value.id}/appearance`
                : "/studio/ticker/groups",
            draft.value.id ? "PATCH" : "POST",
            draft.value,
        );
        groups.value = [
            group,
            ...groups.value.filter((saved) => saved.id !== group.id),
        ];
        setDraft(group);
        notice.value = "Group saved. Send it live to apply changes.";
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
async function publish(composition, message) {
    if (!ready.value)
        throw Error(
            "Save a ticker group with at least one message before sending it live.",
        );
    working.value = true;
    try {
        const result = await api("/studio/ticker/live", "POST", {
            composition,
            group_id: draft.value.id,
            revision: draft.value.revision,
            ...tickerPlaybackFields(draft.value, message),
        });
        previewPlaying.value = false;
        return result;
    } finally {
        working.value = false;
    }
}
async function sendMessages(message) {
    error.value = "";
    try {
        emit("live", await publish(undefined, message));
    } catch (e) {
        error.value = e.message;
    }
}
async function control(action) {
    working.value = true;
    error.value = "";
    try {
        emit(
            "live",
            await api(
                "/studio/ticker/live",
                action === "stop" ? "DELETE" : "PATCH",
                action === "stop"
                    ? undefined
                    : { action, playback_id: ticker.value.playback_id },
            ),
        );
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
async function remove() {
    if (
        !confirm(
            "Delete this ticker group? Its live copy will keep running until you stop it.",
        )
    )
        return;
    working.value = true;
    error.value = "";
    try {
        await api(`/studio/ticker/groups/${draft.value.id}`, "DELETE");
        groups.value = groups.value.filter(
            (group) => group.id !== draft.value.id,
        );
        setDraft();
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
function previewToggle() {
    previewAnchor.value = Date.now();
    previewPlaying.value = !previewPlaying.value;
}
function leave(event) {
    if (dirty.value || contentEditor.value?.dirty) {
        event.preventDefault();
        event.returnValue = "";
    }
}
onMounted(() => {
    void load();
    timer = setInterval(() => {
        if (props.active && !dirty.value && !document.hidden) void load();
    }, 5000);
    clock = setInterval(() => (now.value = Date.now()), 500);
    window.addEventListener("beforeunload", leave);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    clearInterval(clock);
    window.removeEventListener("beforeunload", leave);
});
defineExpose({ publish });
</script>
<template>
    <div class="ticker-workspace">
        <aside class="library panel">
            <OpenInCompanion library="ticker" :context="{ group: draft.id }" />
            <div class="panel-heading">
                <div>
                    <p class="eyebrow">YOUR LIBRARY</p>
                    <h2>Ticker</h2>
                </div>
                <span class="count">{{ groups.length }}</span>
            </div>
            <div v-if="libraryView !== 'editor'" class="library-search">
                <Search :size="14" /><input
                    v-model="query"
                    aria-label="Search ticker groups"
                    placeholder="Search messages…"
                />
            </div>
            <nav
                class="song-library-filters"
                aria-label="Ticker library filter"
            >
                <button
                    :aria-pressed="libraryView === 'all'"
                    @click="libraryView = 'all'"
                >
                    All groups
                </button>
                <button
                    :aria-pressed="libraryView === 'bookmarked'"
                    @click="libraryView = 'bookmarked'"
                >
                    <Bookmark :size="13" />Bookmarked
                </button>
                <button
                    :aria-pressed="libraryView === 'editor'"
                    @click="libraryView = 'editor'"
                >
                    Create<span
                        v-if="contentEditor?.dirty"
                        class="editor-draft-dot"
                    ></span>
                </button>
            </nav>
            <button
                v-if="libraryView === 'editor'"
                class="new-item"
                :disabled="editorSession.saving"
                @click="newGroup"
            >
                <Plus :size="16" />Create group
            </button>
            <ContentLibraryEditor
                ref="contentEditor"
                v-show="libraryView === 'editor'"
                kind="ticker"
                :memory="memory.editor"
                :session="editorSession"
                :commit="contentSaved"
                :remove="
                    (id) => {
                        groups = groups.filter((group) => group.id !== id);
                    }
                "
                @cancel="libraryView = 'all'"
            />
            <div v-show="libraryView !== 'editor'" class="library-items">
                <div
                    v-for="group in filtered"
                    :key="group.id"
                    class="library-row"
                >
                    <button
                        class="library-item"
                        :class="{ selected: draft.id === group.id }"
                        :disabled="working"
                        @click="choose(group)"
                    >
                        <span class="item-symbol"
                            ><CuePathGlyph name="ticker" :variant="draft.id === group.id ? 'solid' : 'outline'" :size="17" /></span
                        ><span class="item-description"
                            ><strong>{{ group.name }}</strong
                            ><small
                                >{{ group.messages.length }} messages</small
                            ></span
                        >
                    </button>
                    <button
                        class="icon-button library-edit"
                        :aria-label="`Edit ${group.name}`"
                        :disabled="editorSession.saving"
                        @click="openEditor(group)"
                    >
                        <Pencil :size="16" />
                    </button>
                    <button
                        class="icon-button song-bookmark"
                        :aria-label="`Bookmark ${group.name}`"
                        :aria-pressed="memory.bookmarks.includes(group.id)"
                        @click="toggleBookmark(group.id)"
                    >
                        <Bookmark
                            :size="15"
                            :fill="
                                memory.bookmarks.includes(group.id)
                                    ? 'currentColor'
                                    : 'none'
                            "
                        />
                    </button>
                </div>
                <p v-if="!filtered.length" class="field-help ticker-empty">
                    {{
                        libraryView === "bookmarked"
                            ? "No bookmarks yet."
                            : "Open the Create tab to add an announcement group."
                    }}
                </p>
            </div>
            <footer v-if="libraryView !== 'editor'" class="library-note">
                Saved groups are shared with your team.
            </footer>
        </aside>
        <section class="editor panel">
            <ProductionControls />
            <div class="panel-heading">
                <div>
                    <p class="eyebrow">PREPARE</p>
                    <h2>{{ draft.name || "Create a group" }}</h2>
                </div>
                <span v-if="dirty" class="unsaved">Unsaved</span>
            </div>
            <section
                v-if="ticker"
                class="ticker-live-controls"
                aria-label="Live ticker controls"
            >
                <h3>Live ticker · {{ ticker.name }}</h3>
                <p class="field-help">
                    {{ tickerPlaying ? "Scrolling" : "Paused or finished" }}
                    · This output only
                </p>
                <div class="ticker-row-actions">
                    <button
                        class="secondary"
                        :disabled="working || busy"
                        @click="control(tickerPlaying ? 'pause' : 'play')"
                    >
                        <component
                            :is="tickerPlaying ? Pause : Play"
                            :size="14"
                        />{{
                            tickerPlaying ? "Pause ticker" : "Resume ticker"
                        }}</button
                    ><button
                        class="secondary"
                        :disabled="working || busy"
                        @click="control('stop')"
                    >
                        <Square :size="14" />Stop ticker
                    </button>
                </div>
            </section>
            <div class="editor-scroll">
                <p v-if="error || refreshError" class="ticker-error" role="alert">
                    {{ error || refreshError }}
                </p>
                <div class="ticker-display-settings">
                    <h3>Scrolling</h3>
                    <label
                        >Speed · {{ draft.config.speed }} pixels/second<input
                            v-model.number="draft.config.speed"
                            aria-label="Scroll speed"
                            type="range"
                            min="30"
                            max="200"
                            :disabled="working"
                    /></label>
                    <label
                        >Direction<select
                            v-model="draft.config.direction"
                            aria-label="Scroll direction"
                            :disabled="working"
                        >
                            <option value="left">Right to left</option>
                            <option value="right">Left to right</option>
                        </select></label
                    >
                    <label
                        >Position<select
                            v-model="draft.config.position"
                            aria-label="Ticker position"
                            :disabled="working"
                        >
                            <option value="bottom">Bottom</option>
                            <option value="top">Top</option>
                        </select></label
                    >
                    <label class="ticker-check"
                        ><input
                            type="checkbox"
                            v-model="draft.config.loop"
                            :disabled="working"
                        />Loop messages</label
                    >
                </div>
                <details class="ticker-appearance">
                    <summary>Appearance</summary>
                    <label
                        >Font<select
                            v-model="draft.config.font_family"
                            aria-label="Ticker font"
                            :disabled="working"
                        >
                            <option
                                v-for="font in [
                                    'Arial',
                                    'Verdana',
                                    'Georgia',
                                    'Trebuchet MS',
                                ]"
                                :key="font"
                            >
                                {{ font }}
                            </option>
                        </select></label
                    >
                    <label
                        >Text size<input
                            v-model.number="draft.config.font_size"
                            aria-label="Ticker text size"
                            type="number"
                            min="24"
                            max="80"
                            :disabled="working"
                    /></label>
                    <div class="ticker-colours">
                        <label
                            >Background<input
                                v-model="draft.config.background"
                                aria-label="Ticker background colour"
                                type="color"
                                :disabled="working" /></label
                        ><label
                            >Text<input
                                v-model="draft.config.foreground"
                                aria-label="Ticker text colour"
                                type="color"
                                :disabled="working"
                        /></label>
                    </div>
                    <p class="field-help">
                        The ticker overlays full-size graphics and media. Choose
                        top or bottom to avoid covering important text.
                    </p>
                </details>
                <section aria-label="Ticker messages">
                    <div class="ticker-messages-heading">
                        <h3>Messages · {{ draft.messages.length }}</h3>
                        <button type="button" class="secondary small" :disabled="busy || !ready"
                            @click="sendMessages()"><Send :size="14" />Send all</button>
                    </div>
                    <article
                        v-for="(message, index) in draft.messages"
                        :key="message.id"
                        class="ticker-message"
                    >
                        <p class="ticker-message-text">{{ message.body }}</p>
                        <button type="button" class="icon-button" :disabled="busy || !ready"
                            :aria-label="`Send ticker message ${index + 1} to Live`" title="Send message to Live"
                            @click="sendMessages(message)"><Send :size="16" /></button>
                    </article>
                    <p v-if="!draft.id" class="field-help">
                        Choose a group from the library. Use the Create tab to add or edit messages.
                    </p>
                </section>
                <div class="ticker-preview-controls">
                    <button
                        class="secondary small"
                        :disabled="
                            !preview || working || ticker?.group_id === draft.id
                        "
                        @click="previewToggle"
                    >
                        <component
                            :is="previewPlaying ? Pause : Play"
                            :size="14"
                        />{{
                            previewPlaying ? "Pause preview" : "Play preview"
                        }}
                    </button>
                </div>
            </div>
            <footer v-if="draft.id && (dirty || notice)" class="editor-footer">
                <button
                    class="secondary"
                    :disabled="!valid || !dirty || working"
                    @click="save"
                >
                    <Save :size="15" />Save settings</button
                ><span v-if="notice" class="inline-status" role="status">{{
                    notice
                }}</span
                ><button
                    v-if="draft.id"
                    class="icon-button danger"
                    aria-label="Delete ticker group"
                    :disabled="working"
                    @click="remove"
                >
                    <Trash2 :size="17" />
                </button>
            </footer>
        </section>
    </div>
</template>
<style scoped>
.ticker-workspace {
    grid-column: span 2;
    display: grid;
    grid-template-columns: clamp(190px, 17vw, 240px) minmax(0, 1fr);
    gap: 18px;
    height: 100%;
    min-width: 0;
    min-height: 0;
}
.library,
.editor {
    display: flex;
    flex-direction: column;
    height: 100%;
    min-height: 0;
}
.ticker-library-actions {
    padding: 0 14px 14px;
}
.ticker-group-name {
    padding: 12px 18px 0;
}
.ticker-messages-heading { display:flex; align-items:center; justify-content:space-between; gap:8px; }
.ticker-message {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    overflow-wrap: anywhere;
    padding: 10px;
    border: 1px solid #deded4;
    border-radius: 6px;
    margin: 12px 0;
}
.ticker-message textarea {
    width: 100%;
    resize: vertical;
}
.ticker-row-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
.ticker-colours {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}
.ticker-colours input {
    height: 36px;
    padding: 4px;
}
.ticker-check {
    display: flex;
    align-items: center;
    gap: 8px;
}
.ticker-check input {
    width: 14px;
    flex: 0 0 14px;
    margin: 0;
}
.ticker-live-controls {
    border-top: 1px solid #deded4;
    padding-top: 16px;
    margin-top: 18px;
}
.ticker-preview-controls {
    margin-top: 16px;
}
.ticker-error {
    color: #a43232;
    background: #fff1ef;
    padding: 12px;
    border-radius: 5px;
}
.ticker-empty {
    padding: 14px;
}
@media (max-width: 1100px) {
    .ticker-workspace {
        grid-column: 1 / -1;
    }
}
@media (max-width: 680px) {
    .ticker-workspace {
        grid-template-columns: minmax(0, 1fr);
    }
    .library,
    .editor {
        min-height: 360px;
        height: auto;
    }
}
</style>

<style scoped>
.library-search {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 0 14px 14px;
}
.library-search input {
    min-width: 0;
    width: 100%;
}
</style>
<style scoped>
.ticker-library-actions .new-item {
    width: 100%;
    margin: 0;
}
.library-search {
    margin: 0 14px 14px;
    padding: 8px;
    border: 1px solid #dedfd7;
    border-radius: 5px;
    color: #92998a;
}
.library-search > svg {
    flex: none;
}
.library-search input {
    border: 0;
    padding: 0;
    background: transparent;
    font-size: 11px;
}
.panel-heading h2 {
    overflow-wrap: anywhere;
}
</style>
