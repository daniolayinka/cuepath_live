<script setup>
import {
    ref,
    computed,
    watch,
    onMounted,
    onBeforeUnmount,
    nextTick,
} from "vue";
import { Download } from "lucide-vue-next";
import { api } from "../lib/api";
import { slidePalette } from "../lib/word-slide-style";
import { splitOverflowSlide } from "../lib/word-slide-pagination";
import NativePresentation from "./NativePresentation.vue";
const props = defineProps({
    asset: Object,
    groupId: { type: String, required: true },
    resolveGroup: Function,
    memory: Object,
});
const emit = defineEmits(["saved", "created", "close", "preview", "cancelled"]);
const current = ref(props.asset),
    draft = ref(null),
    error = ref(""),
    notice = ref(""),
    working = ref(false),
    file = ref(null),
    page = ref(1);
const settings = ref({
    template: "editorial",
    appearance: "light",
    primary: "#0f2b6a",
    accent: "#9bb202",
});
const checking = ref(false),
    checkPage = ref(1),
    checked = ref(false),
    overflow = ref([]);
const presenterNotes = ref({});
const selectedSlide = computed(() => draft.value?.slides[page.value - 1]);
const attempts = ref(0);
const paused = ref(false);
const thumbnailPalette = computed(() =>
    slidePalette(draft.value || settings.value),
);
const recoverable = ref(null);
let loadingDocument = false;
function restoreEdits() {
    if (!recoverable.value || !draft.value) return;
    const { presenter_notes, ...edits } = JSON.parse(JSON.stringify(recoverable.value));
    if (presenter_notes) presenterNotes.value = presenter_notes;
    Object.assign(draft.value, edits);
    recoverable.value = null;
}
let fitTimer;
function slideExcerpt(slide) {
    return slide.blocks
        .filter((block) => block.type === "text")
        .map(
            (block) =>
                (block.list?.label ? block.list.label + " " : "") +
                block.runs.map((run) => run.text).join(""),
        )
        .join(" ")
        .slice(0, 200);
}
let timer,
    accepting = false,
    disposed = false;
function setAsset(asset) {
    current.value = asset;
    if (["review", "ready"].includes(asset.status)) {
        loadingDocument = true;
        draft.value = JSON.parse(JSON.stringify(asset.metadata));
        presenterNotes.value = { ...asset.presenter_notes };
        for (const slide of draft.value.slides) slide.section_id ??= slide.id;
        recoverable.value = props.memory?.slideEdits?.[asset.id] ?? null;
        loadingDocument = false;
        checked.value = false;
    }
}
const statusCheckFailed = ref(false);
async function poll() {
    if (!current.value || disposed) return;
    statusCheckFailed.value = false;
    error.value = "";
    try {
        const asset = await api(`/studio/word-slides/${current.value.id}`);
        if (disposed) return;
        setAsset(asset);
        if (asset.status === "processing") timer = setTimeout(poll, 2000);
    } catch (e) {
        statusCheckFailed.value = true;
        error.value = e.message;
    }
}
onMounted(async () => {
    if (current.value) await poll();
    else
        try {
            settings.value = {
                ...settings.value,
                ...(await api("/studio/word-slides/branding")),
            };
        } catch (e) {
            error.value = e.message;
        }
});
onBeforeUnmount(() => {
    disposed = true;
    clearTimeout(timer);
    clearTimeout(fitTimer);
});
watch(
    draft,
    () => {
        checked.value = false;
        clearTimeout(fitTimer);
        if (draft.value && !checking.value)
            fitTimer = setTimeout(checkFit, 600);
    },
    { deep: true, flush: "sync" },
);
watch([draft, presenterNotes], () => {
    if (loadingDocument || !draft.value || !props.memory || !current.value?.id) return;
    const { title, template, appearance, primary, accent, slides } = draft.value;
    const edits = props.memory.slideEdits ||= {};
    edits[current.value.id] = { title, template, appearance, primary, accent, slides, presenter_notes: { ...presenterNotes.value } };
}, { deep: true, flush: "sync" });
watch(
    [draft, page, checking],
    () => {
        if (draft.value && !checking.value)
            emit("preview", {
                id: current.value.id,
                kind: "presentation",
                source: "native",
                metadata: draft.value,
                page: page.value,
                fit: "contain",
                keep_graphics: false,
            });
    },
    { deep: true },
);
async function convert() {
    error.value = "";
    if (!file.value) return;
    if (!/\.docx$/i.test(file.value.name)) {
        error.value = "Choose a DOCX document.";
        return;
    }
    if (file.value.size > 10 * 1024 * 1024) {
        error.value = "Choose a DOCX no larger than 10 MB.";
        return;
    }
    working.value = true;
    const hadGroup = !!props.groupId;
    let resolvedGroup = null;
    try {
        const groupId = props.resolveGroup
            ? await props.resolveGroup(file.value.name.replace(/\.docx$/i, ""))
            : props.groupId;
        if (!groupId) throw Error("Enter a group name before converting.");
        resolvedGroup = groupId;
        const form = new FormData();
        form.append("document", file.value);
        form.append("group_id", groupId);
        for (const key of ["template", "appearance", "primary", "accent"])
            form.append(key, settings.value[key]);
        const asset = await api("/studio/word-slides", "POST", form);
        setAsset(asset);
        emit("created", asset);
        await poll();
    } catch (e) {
        error.value =
            !hadGroup && resolvedGroup
                ? `The group was saved. Retry will use the same group. ${e.message}`
                : e.message;
    } finally {
        working.value = false;
    }
}
async function cancelConversion() {
    if (!confirm("Cancel this conversion and remove its temporary upload?"))
        return;
    working.value = true;
    try {
        await api(`/studio/media/assets/${current.value.id}`, "DELETE");
        emit("cancelled", current.value.id);
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
async function checkFit() {
    error.value = "";
    notice.value = "";
    paused.value = false;
    overflow.value = [];
    checked.value = false;
    accepting = true;
    clearTimeout(fitTimer);
    attempts.value = 0;
    checkPage.value = 1;
    checking.value = true;
}
async function measured(result) {
    if (
        !checking.value ||
        !accepting ||
        result.id !== draft.value.slides[checkPage.value - 1]?.id
    )
        return;
    accepting = false;
    await new Promise((resolve) => setTimeout(resolve, 0));
    if (disposed || !checking.value) return;
    if (result.imageError) {
        overflow.value.push(result.id);
        error.value =
            "An image could not load. Check the connection before saving.";
    }
    if (result.overflow) {
        const parts = splitOverflowSlide(
            draft.value.slides[checkPage.value - 1],
            crypto.randomUUID(),
        );
        if (parts && attempts.value++ < 10000) {
            accepting = true;
            draft.value.slides.splice(checkPage.value - 1, 1, ...parts);
            return;
        }
        overflow.value.push(result.id);
    }
    if (checkPage.value < draft.value.slides.length) {
        accepting = true;
        checkPage.value++;
    } else {
        checking.value = false;
        checked.value = overflow.value.length === 0;
        notice.value = checked.value
            ? ""
            : "Some slides still need adjustment.";
        page.value = Math.min(page.value, draft.value.slides.length);
    }
}
function split() {
    const parts = splitOverflowSlide(selectedSlide.value, crypto.randomUUID());
    if (parts) draft.value.slides.splice(page.value - 1, 1, ...parts);
}
async function save() {
    working.value = true;
    error.value = "";
    try {
        const result = await api(
            `/studio/word-slides/${current.value.id}`,
            "PUT",
            {
                presenter_notes: presenterNotes.value,
                ...Object.fromEntries(
                    [
                        "title",
                        "template",
                        "appearance",
                        "primary",
                        "accent",
                        "slides",
                    ].map((key) => [key, draft.value[key]]),
                ),
            },
        );
        if (props.memory?.slideEdits) delete props.memory.slideEdits[current.value.id];
        emit("saved", result);
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
</script>
<template>
    <section class="word-editor" aria-label="Word presentation editor">
        <button v-if="recoverable" class="secondary" @click="restoreEdits">
            Restore local slide edits
        </button>
        <div class="field-row">
            <h3>
                {{
                    current?.status === "failed"
                        ? "Conversion could not finish"
                        : draft
                          ? "Review slides"
                          : "Create slides from DOCX"
                }}
            </h3>
            <button
                class="text-button"
                :disabled="working || checking"
                @click="emit('close')"
            >
                Close
            </button>
        </div>
        <p v-if="error" role="alert">{{ error }}</p>
        <button v-if="statusCheckFailed" class="secondary" @click="poll">Check conversion status</button>
        <p v-if="notice" role="status">{{ notice }}</p>
        <form v-if="!current" @submit.prevent="convert">
            <p v-if="!groupId" class="field-help">
                A new group will use the document name. You can change its name
                above.
            </p>
            <div>
                <a class="starter-download secondary" href="/cuepath-word-slide-starter.docx" download>
                    <Download :size="16" aria-hidden="true" /> Download Word starter (.docx)
                </a>
                <p class="field-help">Replace the sample text in Word. Use Heading 1 for the cover, Heading 2 for each new slide and Heading 3 for a subheading. Start each private cue with “Presenter Notes:” and keep it in one paragraph. Keep typing your note, using commas and full stops as usual. Press Enter only when you want to start a new paragraph.</p>
            </div>
            <label
                >Word document<input
                    class="word-upload"
                    type="file"
                    accept=".docx"
                    required
                    @change="file = $event.target.files[0]"
            /></label>
            <p class="field-help">
                Upload up to 10 MB. Use embedded PNG, JPEG or WebP images up to 2 MB each.
                Remove tables, charts and tracked changes before uploading. CuePath removes its uploaded copy after conversion.
            </p>
            <details class="review-settings">
                <summary>Slide design</summary>
                <div class="settings-fields">
                    <label
                        >Layout<select v-model="settings.template">
                            <option value="editorial">Editorial</option>
                            <option value="signal">Signal</option>
                        </select></label
                    >
                    <label
                        >Appearance<select v-model="settings.appearance">
                            <option value="light">Light</option>
                            <option value="dark">Dark</option>
                        </select></label
                    >
                    <label
                        >Primary colour<input
                            type="color"
                            v-model="settings.primary" /></label
                    ><label
                        >Accent colour<input type="color" v-model="settings.accent"
                    /></label>
                </div>
            </details>
            <button class="primary" :disabled="working || !file">
                {{ working ? "Uploading…" : "Generate slides" }}
            </button>
        </form>
        <div v-else-if="current.status === 'processing'" role="status">
            <p>Waiting for conversion. You can use other Studio sections.</p>
            <p class="field-help">
                Reopen this item in Files to check its progress.
            </p>
            <button
                class="text-button"
                :disabled="working"
                @click="cancelConversion"
            >
                Cancel conversion
            </button>
        </div>
        <div v-else-if="current.status === 'failed'">
            <p role="alert">{{ current.metadata.error }}</p>
            <p>
                No slides were saved. The temporary upload has been cleaned up.
                Select your DOCX again to retry after the reported issue is
                resolved.
            </p>
        </div>
        <div v-else-if="draft">
            <p class="field-help">
                Select a slide to preview. Editing is optional. Live stays
                unchanged.
            </p>
            <div class="review-actions">
                <span role="status">{{
                    checking
                        ? `Arranging slide ${checkPage}…`
                        : checked
                          ? `${draft.slides.length} slides ready`
                          : overflow.length
                            ? "Slides need attention"
                            : "Preparing slides…"
                }}</span>
                <button
                    class="primary"
                    :disabled="!checked || working || checking"
                    @click="save"
                >
                    {{ working ? "Saving…" : "Save presentation" }}
                </button>
            </div>
            <details class="review-settings">
                <summary>Design</summary>
                <div class="settings-fields">
                    <label
                        >Presentation title<input
                            v-model="draft.title"
                            :disabled="checking"
                    /></label>
                    <div class="field-row">
                        <label
                            >Layout<select
                                v-model="draft.template"
                                :disabled="checking"
                            >
                                <option value="editorial">Editorial</option>
                                <option value="signal">Signal</option>
                            </select></label
                        ><label
                            >Appearance<select
                                v-model="draft.appearance"
                                :disabled="checking"
                            >
                                <option value="light">Light</option>
                                <option value="dark">Dark</option>
                            </select></label
                        >
                    </div>
                    <div class="field-row">
                        <label
                            >Primary<input
                                type="color"
                                v-model="draft.primary"
                                :disabled="checking" /></label
                        ><label
                            >Accent<input
                                type="color"
                                v-model="draft.accent"
                                :disabled="checking" /></label
                        >
                    </div>
                </div>
            </details>
            <nav class="slide-navigation" aria-label="Slide navigation">
                <button
                    class="secondary"
                    :disabled="page <= 1 || checking"
                    @click="page--"
                >
                    Previous
                </button>
                <span>Slide {{ page }} of {{ draft.slides.length }}</span>
                <button
                    class="secondary"
                    :disabled="page >= draft.slides.length || checking"
                    @click="page++"
                >
                    Next
                </button>
            </nav>
            <details v-if="selectedSlide" class="review-settings">
                <summary>Edit slide {{ page }}</summary>
                <div class="settings-fields">
                    <template v-if="selectedSlide">
                        <label>Private presenter notes
                            <textarea v-model="presenterNotes[selectedSlide.section_id]" rows="4"></textarea>
                        </label>
                        <label
                            >Slide title<textarea
                                v-model="selectedSlide.title"
                                :disabled="checking"
                            ></textarea>
                        </label>
                        <label
                            >Layout<select
                                v-model="selectedSlide.layout"
                                :disabled="checking"
                            >
                                <option value="cover">Cover</option>
                                <option value="content">Content</option>
                                <option value="image">Content and image</option>
                                <option value="content-list">
                                    Content and list
                                </option>
                                <option value="lists">Lists</option>
                                <option value="cover-image">
                                    Cover with image
                                </option>
                                <option value="image-background">
                                    Image background
                                </option>
                            </select></label
                        >
                        <label v-if="selectedSlide.layout === 'cover-image'"
                            >Image treatment<select
                                v-model="selectedSlide.cover_style"
                                :disabled="checking"
                            >
                                <option value="split">Split</option>
                                <option value="background">
                                    Background, side title
                                </option>
                            </select></label
                        >
                        <label
                            v-if="
                                [
                                    'image',
                                    'cover-image',
                                    'image-background',
                                ].includes(selectedSlide.layout)
                            "
                            >Image<select
                                v-model="selectedSlide.image_ref"
                                :disabled="checking"
                            >
                                <option
                                    v-for="(image, ref) in draft.assets"
                                    :key="ref"
                                    :value="ref"
                                >
                                    Image
                                    {{
                                        Object.keys(draft.assets).indexOf(ref) +
                                        1
                                    }}
                                </option>
                            </select></label
                        >
                        <div
                            v-for="(block, index) in selectedSlide.blocks"
                            :key="index"
                            class="word-block"
                        >
                            <p v-if="block.type === 'image'" class="field-help">
                                Document image{{
                                    block.floating
                                        ? " · floating image: check placement"
                                        : ""
                                }}
                            </p>
                            <template v-else
                                ><label
                                    v-for="(run, runIndex) in block.runs"
                                    :key="runIndex"
                                    >{{ block.list?.label || "Text"
                                    }}<textarea
                                        v-model="run.text"
                                        :disabled="checking"
                                        :class="{
                                            bold: run.bold,
                                            italic: run.italic,
                                        }"
                                    ></textarea></label
                            ></template>
                        </div>
                        <button
                            class="text-button"
                            :disabled="checking"
                            @click="split"
                        >
                            Split this slide
                        </button>
                    </template>
                </div>
            </details>
            <div
                class="slide-thumbnails"
                :style="thumbnailPalette"
                aria-label="Slides"
            >
                <button
                    v-for="(slide, index) in draft.slides"
                    :key="slide.id"
                    type="button"
                    class="slide-thumbnail"
                    :class="{
                        selected: page === index + 1,
                        flagged: overflow.includes(slide.id),
                    }"
                    :aria-label="`Slide ${index + 1}: ${slide.title || slideExcerpt(slide).slice(0, 55) || 'Continuation'}`"
                    :aria-current="page === index + 1 ? 'true' : undefined"
                    :disabled="checking"
                    @click="page = index + 1"
                >
                    <span class="thumbnail-sheet" aria-hidden="true">
                        <strong>{{ slide.title }}</strong><span>{{
                            slideExcerpt(slide)
                        }}</span>
                    </span>
                    <span class="thumbnail-caption"
                        >{{ index + 1 }}.
                        {{
                            slide.title ||
                            slideExcerpt(slide).slice(0, 55) ||
                            "Continuation"
                        }}{{
                            overflow.includes(slide.id)
                                ? " · Needs attention"
                                : ""
                        }}</span
                    >
                </button>
            </div>
            <div v-if="(overflow.length || paused) && !checking" role="alert">
                <p>
                    {{
                        paused
                            ? "Preparation paused. Resume when ready."
                            : "Some slides need attention. Open a marked slide to edit it, then retry."
                    }}
                </p>
                <button class="secondary" @click="checkFit">
                    Retry preparation
                </button>
            </div>
            <button
                v-if="checking"
                class="text-button"
                @click="
                    checking = false;
                    accepting = false;
                    paused = true;
                "
            >
                Cancel fit check
            </button>
            <div v-if="checking" class="word-measure" aria-hidden="true">
                <NativePresentation
                    :key="draft.slides[checkPage - 1].id + ':' + attempts"
                    :metadata="draft"
                    :page="checkPage"
                    @overflow="measured"
                />
            </div>
        </div>
    </section>
</template>
<style scoped>
.word-editor {
    padding: 16px;
    display: flex;
    flex-direction: column;
    gap: 16px;
    color: var(--ui-ink);
}
form,
.word-editor > div:not(.field-row),
.settings-fields {
    display: grid;
    align-content: start;
    gap: 14px;
}
label {
    display: grid;
    gap: 6px;
}
.field-row {
    display: flex;
    gap: 12px;
    align-items: center;
    flex-wrap: wrap;
}
.starter-download {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    min-height: 40px;
    padding: 8px 14px;
    border: 1px solid var(--ui-border);
    border-radius: 6px;
    font-weight: 600;
    text-decoration: none;
}
input.word-upload {
    width: 100%;
    min-width: 0;
    box-sizing: border-box;
    padding: 8px;
    background: var(--ui-surface);
    cursor: pointer;
}
.word-upload::file-selector-button {
    padding: 8px 12px;
    margin-inline-end: 12px;
    border: 0;
    border-radius: 4px;
    background: var(--ui-ink);
    color: var(--ui-surface);
    font: inherit;
    font-weight: 600;
    cursor: pointer;
}
textarea {
    width: 100%;
    min-height: 84px;
    box-sizing: border-box;
    background: var(--ui-control, var(--cuepath-white));
    color: var(--ui-ink);
    border: 1px solid var(--ui-border);
    border-radius: 6px;
    padding: 10px;
    font: inherit;
}
.word-block {
    border-top: 1px solid var(--ui-border);
    padding-top: 12px;
}
.bold {
    font-weight: 700;
}
.italic {
    font-style: italic;
}
.word-measure {
    position: fixed;
    left: -10000px;
    top: 0;
    width: 1920px;
    height: 1080px;
    pointer-events: none;
    visibility: hidden;
}
</style>

<style scoped>
.review-actions {
    position: sticky;
    top: 0;
    z-index: 2;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px;
    background: var(--ui-surface, var(--cuepath-white));
    border: 1px solid var(--ui-border);
    border-radius: 8px;
}
.review-settings {
    border: 1px solid var(--ui-border);
    border-radius: 8px;
}
.review-settings summary {
    cursor: pointer;
    padding: 12px;
    font-weight: 600;
}
.settings-fields {
    padding: 12px;
}
.slide-navigation {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.slide-thumbnails {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}
.slide-thumbnail {
    min-width: 0;
    padding: 6px;
    border: 2px solid var(--ui-border);
    background: transparent;
    color: var(--ui-ink);
    border-radius: 8px;
    text-align: left;
    cursor: pointer;
}
.slide-thumbnail.selected {
    border-color: var(--cuepath-lime);
}
.slide-thumbnail:focus-visible {
    outline: 3px solid var(--cuepath-periwinkle);
    outline-offset: 2px;
}
.thumbnail-sheet {
    aspect-ratio: 16 / 9;
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 10px;
    overflow: hidden;
    box-sizing: border-box;
    background: var(--slide-paper);
    color: var(--slide-ink);
    border-left: 4px solid var(--slide-accent);
}
.thumbnail-sheet strong {
    font-size: 12px;
    line-height: 1.2;
}
.thumbnail-sheet > span {
    font-size: 9px;
    line-height: 1.3;
}
.thumbnail-caption {
    display: block;
    font-size: 12px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    padding-top: 6px;
}
.slide-thumbnail.flagged {
    border-style: dashed;
}
@media (max-width: 600px) {
    .review-actions {
        flex-wrap: wrap;
    }
}
</style>
