<script setup>
import { computed, onMounted, onBeforeUnmount, ref } from "vue";
import { Head, router } from "@inertiajs/vue3";
import { ArrowLeft, Download, Upload, Check, Search } from "lucide-vue-next";
import { api } from "../lib/api";
const props = defineProps({ bookmarkUrl: String, workspaceName: String });
const incoming = ref(null),
    rows = ref([]),
    selected = ref(new Set()),
    scope = ref(""),
    query = ref(""),
    previewIndex = ref(null);
const busy = ref(false),
    error = ref(""),
    confirmed = ref(false),
    allowCopies = ref(false),
    help = ref(false),
    transferState = ref(""),
    queue = ref([]),
    result = ref(null),
    progress = ref(0);
const input = ref(null);
const sourceOrigin = "https://app.cloudofworship.com";
const bridge = new URLSearchParams(location.search).get("bridge");
let readyTimer,
    accepted = false;
const sourceGroups = computed(() =>
    [...new Set(rows.value.map((row) => row.churchId))].map((id) => ({
        id,
        count: rows.value.filter((row) => row.churchId === id).length,
    })),
);
const scoped = computed(() =>
    rows.value.filter(
        (row) => scope.value === "ALL" || `id:${row.churchId}` === scope.value,
    ),
);
const filtered = computed(() =>
    scoped.value.filter((row) =>
        `${row.title} ${row.artist}`
            .toLowerCase()
            .includes(query.value.toLowerCase()),
    ),
);
const detail = computed(() =>
    rows.value.find((row) => row.index === previewIndex.value),
);
const newCount = computed(
    () => rows.value.filter((row) => row.status === "new").length,
);
const duplicateCount = computed(
    () =>
        rows.value.filter((row) =>
            ["duplicate", "duplicate_batch", "conflict"].includes(row.status),
        ).length,
);
const canSelect = (row) =>
    row.status !== "invalid" && (row.status === "new" || allowCopies.value);
function status(row) {
    return {
        new: "New song",
        duplicate: "Already in your library",
        duplicate_batch: "Repeated in this transfer",
        conflict: "Same title · review version",
        invalid: "Needs correction",
    }[row.status];
}
function toggle(row, checked) {
    const next = new Set(selected.value);
    if (checked && canSelect(row)) next.add(row.index);
    else next.delete(row.index);
    selected.value = next;
    queue.value = [];
    confirmed.value = false;
}
function selectNew() {
    selected.value = new Set(
        filtered.value
            .filter((row) => row.status === "new")
            .map((row) => row.index),
    );
    queue.value = [];
    confirmed.value = false;
}
function changeScope() {
    selectNew();
    previewIndex.value = scoped.value[0]?.index ?? null;
}
function copiesChanged() {
    if (!allowCopies.value)
        selected.value = new Set(
            [...selected.value].filter(
                (index) => rows.value[index]?.status === "new",
            ),
        );
    confirmed.value = false;
    queue.value = [];
}
function acceptPayload(raw) {
    if (
        !raw ||
        raw.source !== "cloudofworship" ||
        raw.version !== 1 ||
        !Array.isArray(raw.songs) ||
        !raw.songs.length ||
        raw.songs.length > 5000
    )
        throw Error(
            "Choose a Cloud of Worship transfer with 1–5,000 songs, created by the Stream Assets bookmark.",
        );
    if (new Blob([JSON.stringify(raw)]).size > 8 * 1024 * 1024)
        throw Error("The transfer exceeds 8 MB. Use a smaller transfer.");
    incoming.value = {
        source: "cloudofworship",
        version: 1,
        songs: raw.songs.map((song) => ({
            id: song?.id,
            title: song?.title,
            artist: song?.artist ?? "",
            lyrics: song?.lyrics,
            churchId: song?.churchId ?? "",
        })),
    };
    result.value = null;
    queue.value = [];
    confirmed.value = false;
}
async function review() {
    busy.value = true;
    error.value = "";
    try {
        const data = await api(
            "/studio/songs/import/preview",
            "POST",
            incoming.value,
        );
        rows.value = data.rows;
        scope.value =
            sourceGroups.value.length === 1
                ? `id:${sourceGroups.value[0].id}`
                : "";
        selected.value = new Set(
            sourceGroups.value.length === 1
                ? rows.value
                      .filter((row) => row.status === "new")
                      .map((row) => row.index)
                : [],
        );
        previewIndex.value = rows.value[0]?.index ?? null;
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
async function chooseFile(event) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;
    error.value = "";
    try {
        if (file.size > 8 * 1024 * 1024)
            throw Error("The transfer file exceeds 8 MB.");
        acceptPayload(JSON.parse(await file.text()));
        await review();
    } catch (e) {
        error.value =
            e instanceof SyntaxError
                ? "This is not a valid song transfer JSON file."
                : e.message;
    }
}
async function receive(event) {
    if (
        !bridge ||
        event.origin !== sourceOrigin ||
        event.source !== window.opener ||
        event.data?.nonce !== bridge ||
        event.data.type !== "stream-assets-song-import-payload"
    )
        return;
    if (accepted) {
        window.opener.postMessage(
            { type: "stream-assets-song-import-received", nonce: bridge },
            sourceOrigin,
        );
        return;
    }
    try {
        acceptPayload(event.data.payload);
        accepted = true;
        clearInterval(readyTimer);
        window.opener.postMessage(
            { type: "stream-assets-song-import-received", nonce: bridge },
            sourceOrigin,
        );
        transferState.value =
            "Songs received from your Cloud of Worship browser. Review them below.";
        await review();
    } catch (e) {
        error.value = e.message;
    }
}
async function importSelected() {
    if (!confirmed.value || !selected.value.size || busy.value) return;
    if (!queue.value.length) {
        const indices = [...selected.value].sort((a, b) => a - b);
        queue.value = [];
        for (let index = 0; index < indices.length; index += 100)
            queue.value.push({
                id: crypto.randomUUID(),
                indices: indices.slice(index, index + 100),
                done: false,
            });
        result.value = { imported: 0, skipped: 0 };
    }
    busy.value = true;
    error.value = "";
    try {
        for (const batch of queue.value) {
            if (batch.done) continue;
            const response = await api("/studio/songs/import", "POST", {
                ...incoming.value,
                selected: batch.indices,
                allow_copies: allowCopies.value,
                confirmed: true,
                batch_id: batch.id,
            });
            batch.done = true;
            result.value.imported += response.imported;
            result.value.skipped += response.skipped;
            progress.value = queue.value
                .filter((item) => item.done)
                .reduce((count, item) => count + item.indices.length, 0);
        }
        selected.value = new Set();
        confirmed.value = false;
        try {
            const fresh = await api(
                "/studio/songs/import/preview",
                "POST",
                incoming.value,
            );
            rows.value = fresh.rows;
        } catch {}
    } catch (e) {
        error.value = `Import paused. ${e.message} Retry this selection to continue; completed batches are kept.`;
    } finally {
        busy.value = false;
    }
}
const complete = computed(
    () => queue.value.length > 0 && queue.value.every((batch) => batch.done),
);
function leave(event) {
    if (busy.value && queue.value.length) {
        event.preventDefault();
        event.returnValue = "";
    }
}
onMounted(() => {
    window.addEventListener("message", receive);
    window.addEventListener("beforeunload", leave);
    if (bridge && window.opener) {
        transferState.value = "Connecting to the Cloud of Worship tab…";
        const ready = () => {
            try {
                window.opener.postMessage(
                    { type: "stream-assets-song-import-ready", nonce: bridge },
                    sourceOrigin,
                );
            } catch {}
        };
        ready();
        readyTimer = setInterval(ready, 500);
    }
});
onBeforeUnmount(() => {
    clearInterval(readyTimer);
    window.removeEventListener("message", receive);
    window.removeEventListener("beforeunload", leave);
});
</script>
<template>
    <main class="song-import-page">
        <Head title="Import songs" />
        <header class="import-topbar">
            <a href="/" class="import-brand"
                ><img
                    :src="'/newtribes-logo.png'"
                    alt="NewTribes Assembly"
                /><strong>Stream Assets</strong></a
            ><button class="secondary" @click="router.visit('/?section=song')">
                <ArrowLeft :size="16" />Songs
            </button>
        </header>
        <section class="import-heading">
            <p class="eyebrow">BRING YOUR LIBRARY WITH YOU</p>
            <h1>Import songs</h1>
            <p>
                Cloud of Worship → {{ workspaceName }}. Review first; existing
                songs are kept.
            </p>
        </section>
        <p v-if="error" class="import-notice import-error" role="alert">
            {{ error }}
        </p>
        <p v-if="transferState" class="import-notice" role="status">
            {{ transferState }}
        </p>
        <section v-if="!rows.length" class="import-connect panel">
            <div>
                <h2>1. Save the import bookmark</h2>
                <p>
                    In Chrome or Edge, drag this button onto your bookmarks bar.
                    Use this new bookmark in place of the earlier read-only
                    trial.
                </p>
                <a
                    :href="bookmarkUrl"
                    class="import-bookmark"
                    draggable="true"
                    @click.prevent="help = true"
                    >Send songs to Stream Assets</a
                >
                <p v-if="help" class="import-notice">
                    Drag the button to the bookmarks bar. On Mac, ⌘ Shift B
                    shows the bar; on Windows, Ctrl Shift B.
                </p>
            </div>
            <div>
                <h2>2. Open your Cloud of Worship library</h2>
                <p>
                    In the same browser profile, open
                    <a
                        href="https://app.cloudofworship.com/"
                        target="_blank"
                        rel="noopener noreferrer"
                        >Cloud of Worship</a
                    >
                    → My Library → Songs and wait for it to load.
                </p>
                <h2>3. Send songs for review</h2>
                <p>
                    Click the saved bookmark, then
                    <strong>Review in Stream Assets</strong>. Sign in to Stream
                    Assets if prompted. Only song data is transferred.
                </p>
            </div>
            <div class="import-file">
                <h3>Have a transfer file?</h3>
                <p>
                    If a popup cannot open, use Download transfer file in the
                    bookmark panel, then choose it here.
                </p>
                <input
                    ref="input"
                    type="file"
                    accept="application/json,.json"
                    aria-label="Song transfer file"
                    @change="chooseFile"
                /><button
                    class="secondary"
                    :disabled="busy"
                    @click="input.click()"
                >
                    <Upload :size="15" />Choose transfer file</button
                ><button
                    v-if="incoming && error"
                    class="text-button"
                    :disabled="busy"
                    @click="review"
                >
                    Retry review
                </button>
            </div>
        </section>
        <section v-if="rows.length" class="import-review">
            <div class="import-notice">
                <strong
                    >{{ rows.length }} cached records · {{ newCount }} new ·
                    {{ duplicateCount }} duplicates or title matches.</strong
                >
                <p>
                    The online library total is unverified. Source workspace IDs
                    can reflect original contributors; they do not prove
                    ownership. Review the songs you select.
                </p>
            </div>
            <div class="import-controls panel">
                <label
                    >Source workspace IDs<select
                        aria-label="Source workspace IDs"
                        v-model="scope"
                        :disabled="busy"
                        @change="changeScope"
                    >
                        <option disabled value="">
                            Choose the records to review…
                        </option>
                        <option value="ALL">
                            All cached records ({{ rows.length }})
                        </option>
                        <option
                            v-for="group in sourceGroups"
                            :key="group.id"
                            :value="`id:${group.id}`"
                        >
                            {{ group.id || "No workspace ID recorded" }} ({{
                                group.count
                            }})
                        </option>
                    </select></label
                ><label
                    >Find a song
                    <div class="import-search">
                        <Search :size="15" /><input
                            v-model="query"
                            placeholder="Title or artist…"
                            :disabled="busy"
                        /></div
                ></label>
                <div class="import-selection">
                    <button
                        class="secondary"
                        :disabled="busy || !scope"
                        @click="selectNew"
                    >
                        Select new songs</button
                    ><button
                        class="text-button"
                        :disabled="busy"
                        @click="
                            selected = new Set();
                            confirmed = false;
                            queue = [];
                        "
                    >
                        Clear selection
                    </button>
                </div>
            </div>
            <div class="import-review-columns">
                <section
                    class="panel import-records"
                    aria-label="Songs available to import"
                >
                    <p v-if="!scope" class="import-empty">
                        Choose a source group or All cached records to begin.
                    </p>
                    <p v-else-if="!filtered.length" class="import-empty">
                        No songs match this search.
                    </p>
                    <div
                        v-for="row in filtered"
                        :key="row.index"
                        class="import-record"
                        :class="{ chosen: detail?.index === row.index }"
                    >
                        <input
                            type="checkbox"
                            :aria-label="`Select ${row.title}`"
                            :checked="selected.has(row.index)"
                            :disabled="busy || !canSelect(row)"
                            @change="toggle(row, $event.target.checked)"
                        /><button
                            :aria-label="`Preview ${row.title}`"
                            @click="previewIndex = row.index"
                        >
                            <strong>{{ row.title }}</strong><span>{{
                                row.artist || "No artist credit"
                            }}</span
                            ><small
                                :class="{ problem: row.status !== 'new' }"
                                >{{ status(row) }}</small
                            >
                        </button>
                    </div>
                </section>
                <section
                    class="panel import-detail"
                    aria-label="Song import preview"
                >
                    <template v-if="detail"
                        ><h2>{{ detail.title }}</h2>
                        <p>{{ detail.artist || "No artist credit" }}</p>
                        <small
                            >Source workspace ID:
                            {{ detail.churchId || "Not recorded" }}</small
                        >
                        <p v-if="detail.duplicate_id" class="import-notice">
                            Existing song #{{ detail.duplicate_id }} will be
                            kept. This import does not replace it.
                        </p>
                        <p
                            v-for="message in detail.errors"
                            :key="message"
                            class="import-notice import-error"
                        >
                            {{ message }}
                        </p>
                        <h3>Original lyrics</h3>
                        <pre aria-label="Original song lyrics">{{
                            detail.lyrics
                        }}</pre>
                        <h3>{{ detail.sections.length }} lyric slides</h3>
                        <p class="field-help">
                            Blank lines and verse/chorus labels define slides.
                            Long sections are split into smaller slides without
                            dropping words. The title/artist slide is added
                            separately.
                        </p>
                        <div
                            v-for="(slide, index) in detail.sections"
                            :key="index"
                            class="import-slide"
                        >
                            <strong>{{ slide.label }}</strong>
                            <pre>{{ slide.text }}</pre>
                        </div></template
                    >
                </section>
            </div>
            <footer class="panel import-confirm">
                <label class="import-checkbox"
                    ><input
                        v-model="allowCopies"
                        type="checkbox"
                        :disabled="busy || queue.length > 0"
                        @change="copiesChanged"
                    />Allow explicitly selected duplicates as separate
                    copies</label
                ><label class="import-checkbox"
                    ><input
                        v-model="confirmed"
                        type="checkbox"
                        :disabled="busy || complete"
                    />I have reviewed the selected records and want to add them
                    to {{ workspaceName }}.</label
                >
                <div class="import-finish">
                    <span
                        >{{ selected.size }} songs selected<span v-if="busy">
                            · processed {{ progress }}</span
                        ></span
                    ><button
                        v-if="!complete"
                        class="primary"
                        :disabled="busy || !confirmed || !selected.size"
                        @click="importSelected"
                    >
                        <Download :size="16" />{{
                            busy
                                ? "Importing…"
                                : error && queue.length
                                  ? "Retry import"
                                  : `Import ${selected.size} songs`
                        }}</button
                    ><button
                        v-else
                        class="primary"
                        @click="router.visit('/?section=song')"
                    >
                        <Check :size="16" />Open Songs
                    </button>
                </div>
                <p v-if="result" role="status">
                    {{ result.imported }} imported ·
                    {{ result.skipped }} skipped{{
                        complete ? ". Import complete." : "."
                    }}
                </p>
                <p class="field-help">
                    Imported songs use your Stream Assets design defaults. The
                    Cloud of Worship library and your live output stay
                    unchanged.
                </p>
            </footer>
        </section>
    </main>
</template>
<style scoped>
.song-import-page {
    max-width: 1300px;
    margin: auto;
    padding: 20px 28px 50px;
    color: #172239;
}
.import-topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
}
.import-brand {
    display: flex;
    align-items: center;
    gap: 14px;
    color: inherit;
    text-decoration: none;
}
.import-brand img {
    width: 60px;
    height: 50px;
    object-fit: contain;
}
.import-heading {
    margin: 35px 0 24px;
}
.import-heading h1 {
    font-size: 32px;
    margin: 8px 0;
}
.import-heading p {
    color: #737e68;
}
.import-connect {
    padding: 28px;
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 25px;
}
.import-connect h2 {
    font-size: 19px;
    margin: 0 0 10px;
}
.import-connect p {
    line-height: 1.7;
    font-size: 13px;
    color: #6d7866;
}
.import-bookmark {
    display: inline-flex;
    background: #172239;
    color: white;
    text-decoration: none;
    border-radius: 6px;
    padding: 14px 20px;
    margin-top: 12px;
    font-size: 13px;
    font-weight: 700;
    cursor: grab;
}
.import-file {
    grid-column: 1/-1;
    border-top: 1px solid #e5e7dc;
    padding-top: 18px;
}
.import-file input {
    display: none;
}
.import-notice {
    padding: 15px 18px;
    background: #edf2e5;
    border: 1px solid #dfe7d3;
    border-radius: 7px;
    font-size: 13px;
    line-height: 1.6;
    margin-bottom: 16px;
}
.import-notice p {
    margin: 7px 0 0;
}
.import-error {
    background: #fff0eb;
    color: #8c4838;
    border-color: #f2d9cf;
}
.import-controls {
    display: flex;
    gap: 18px;
    align-items: end;
    padding: 18px;
    margin-bottom: 18px;
}
.import-controls label {
    flex: 1;
    min-width: 0;
    margin: 0;
    font-size: 12px;
}
.import-controls select,
.import-controls input {
    min-width: 0;
    width: 100%;
}
.import-search {
    display: flex;
    align-items: center;
    gap: 6px;
}
.import-selection {
    display: flex;
    gap: 8px;
    align-items: center;
    flex-wrap: wrap;
}
.import-review-columns {
    display: grid;
    grid-template-columns: minmax(260px, 35%) minmax(0, 1fr);
    gap: 18px;
    align-items: start;
}
.import-records {
    max-height: 70vh;
    overflow: auto;
    padding: 8px;
}
.import-record {
    display: flex;
    gap: 10px;
    align-items: center;
    padding: 10px;
    border-radius: 5px;
}
.import-record.chosen {
    background: #edf1e5;
}
.import-record > input {
    width: auto;
    flex: none;
}
.import-record > button {
    text-align: left;
    flex: 1;
    min-width: 0;
    background: none;
    border: 0;
    padding: 0;
}
.import-record strong,
.import-record span,
.import-record small {
    display: block;
    overflow-wrap: anywhere;
}
.import-record strong {
    font-size: 13px;
}
.import-record span,
.import-record small {
    font-size: 11px;
    margin-top: 5px;
    color: #78836b;
}
.import-record .problem {
    color: #987144;
}
.import-detail {
    padding: 22px;
    max-height: 70vh;
    overflow: auto;
    min-width: 0;
}
.import-detail h2 {
    font-size: 21px;
}
.import-detail h3 {
    margin-top: 22px;
    font-size: 14px;
}
.import-detail small {
    font-size: 11px;
    color: #737e68;
    overflow-wrap: anywhere;
}
.import-detail pre {
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    font-family: inherit;
    font-size: 13px;
    line-height: 1.7;
    font-family: inherit;
    background: #f8f9f4;
    padding: 14px;
    border: 1px solid #e6e9df;
    border-radius: 6px;
    margin: 10px 0;
}
.import-slide {
    margin-top: 12px;
}
.import-slide > strong {
    font-size: 12px;
    color: #71835c;
}
.import-empty {
    padding: 22px;
    font-size: 13px;
    color: #78836b;
}
.import-confirm {
    padding: 20px;
    margin-top: 18px;
}
.import-checkbox {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 12px;
    margin: 0 0 14px;
}
.import-checkbox > input {
    width: auto;
    flex: none;
    margin: 0;
}
.import-finish {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
}
.import-finish > span {
    font-size: 13px;
}
.field-help {
    font-size: 11px;
    color: #7b866f;
    line-height: 1.6;
    margin: 12px 0 0;
}
@media (max-width: 760px) {
    .song-import-page {
        padding: 18px 14px;
    }
    .import-connect {
        grid-template-columns: 1fr;
        padding: 20px;
    }
    .import-review-columns {
        grid-template-columns: 1fr;
    }
    .import-controls {
        align-items: stretch;
        flex-direction: column;
    }
    .import-records {
        max-height: 40vh;
    }
    .import-detail {
        max-height: 60vh;
    }
    .import-finish {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>
