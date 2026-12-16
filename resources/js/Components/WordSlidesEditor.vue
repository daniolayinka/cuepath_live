<script setup>
import {
    ref,
    computed,
    watch,
    onMounted,
    onBeforeUnmount,
    nextTick,
} from "vue";
import { api } from "../lib/api";
import { splitOverflowSlide } from "../lib/word-slide-pagination";
import NativePresentation from "./NativePresentation.vue";
const props = defineProps({
    asset: Object,
    groupId: { type: String, required: true },
    resolveGroup: Function,
});
const emit = defineEmits(["saved", "created", "close", "preview", "cancelled"]);
const current = ref(props.asset),
    draft = ref(null),
    error = ref(""),
    notice = ref(""),
    working = ref(false),
    file = ref(null),
    page = ref(1),
    refreshLogo = ref(false);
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
const selectedSlide = computed(() => draft.value?.slides[page.value - 1]);
const attempts = ref(0);
let timer,
    accepting = false,
    disposed = false;
function setAsset(asset) {
    current.value = asset;
    if (["review", "ready"].includes(asset.status)) {
        draft.value = structuredClone(asset.metadata);
        checked.value = false;
    }
}
async function poll() {
    if (!current.value || disposed) return;
    try {
        const asset = await api(`/studio/word-slides/${current.value.id}`);
        if (disposed) return;
        setAsset(asset);
        if (asset.status === "processing") timer = setTimeout(poll, 2000);
    } catch (e) {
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
});
watch(
    draft,
    () => {
        checked.value = false;
    },
    { deep: true },
);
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
            ? await props.resolveGroup()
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
    overflow.value = [];
    checked.value = false;
    accepting = true;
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
            ? "All slides fit. Review the continuations before saving."
            : "Some slides still need adjustment.";
        page.value = Math.min(page.value, draft.value.slides.length);
    }
}
function split() {
    const parts = splitOverflowSlide(selectedSlide.value, crypto.randomUUID());
    if (parts) draft.value.slides.splice(page.value - 1, 1, ...parts);
}
async function refresh() {
    try {
        const branding = await api("/studio/word-slides/branding");
        draft.value.logo_url = branding.logo_url;
        draft.value.logo_id = branding.logo_id;
        refreshLogo.value = true;
        notice.value =
            "Current account logo loaded. Save when ready. Live is unchanged.";
    } catch (e) {
        error.value = e.message;
    }
}
async function save() {
    working.value = true;
    error.value = "";
    try {
        const result = await api(
            `/studio/word-slides/${current.value.id}`,
            "PUT",
            {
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
                refresh_logo: refreshLogo.value,
            },
        );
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
        <div class="field-row">
            <h3>Create slides from DOCX</h3>
            <button
                class="text-button"
                :disabled="working || checking"
                @click="emit('close')"
            >
                Close
            </button>
        </div>
        <p v-if="error" role="alert">{{ error }}</p>
        <p v-if="notice" role="status">{{ notice }}</p>
        <form v-if="!current" @submit.prevent="convert">
            <p v-if="!groupId" class="field-help">
                Enter a group name above. It will be saved when you convert.
            </p>
            <label
                >Word document<input
                    type="file"
                    accept=".docx"
                    required
                    @change="file = $event.target.files[0]"
            /></label>
            <p class="field-help">
                DOCX up to 10 MB. Embedded images up to 2 MB each; supported
                images are optimised during conversion. Your original is removed
                after successful conversion.
            </p>
            <label
                >Template<select v-model="settings.template">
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
            <p class="field-help">
                Heading 1: presentation title. Heading 2: new slide. Heading 3:
                subheading. Wording and image order are preserved.
            </p>
            <button class="primary" :disabled="working || !file">
                {{ working ? "Uploading…" : "Convert and review" }}
            </button>
        </form>
        <div v-else-if="current.status === 'processing'" role="status">
            <p>Waiting for conversion. You can use other Studio sections.</p>
            <p class="field-help">
                If this stays queued, a documents queue worker must be started
                on the server.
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
                Remove the failed item and upload a revised document. The
                original has been cleaned up.
            </p>
        </div>
        <div v-else-if="draft">
            <p class="field-help">
                Review this draft before saving. Changes here do not alter Live.
                Check slide fit after changing content or appearance.
            </p>
            <label
                >Presentation title<input
                    v-model="draft.title"
                    :disabled="checking"
            /></label>
            <div class="field-row">
                <label
                    >Template<select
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
                ><button
                    class="text-button"
                    :disabled="checking"
                    @click="refresh"
                >
                    Refresh logo
                </button>
            </div>
            <label
                >Slide<select v-model.number="page" :disabled="checking">
                    <option
                        v-for="(slide, index) in draft.slides"
                        :key="slide.id"
                        :value="index + 1"
                    >
                        {{ index + 1 }}. {{ slide.title || "Continuation" }}
                    </option>
                </select></label
            >
            <template v-if="selectedSlide">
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
                        <option value="content-list">Content and list</option>
                        <option value="lists">Lists</option>
                        <option value="cover-image">Cover with image</option>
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
                        ['image', 'cover-image', 'image-background'].includes(
                            selectedSlide.layout,
                        )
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
                            {{ Object.keys(draft.assets).indexOf(ref) + 1 }}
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
                                :class="{ bold: run.bold, italic: run.italic }"
                            ></textarea></label
                    ></template>
                </div>
                <button class="text-button" :disabled="checking" @click="split">
                    Split this slide
                </button>
            </template>
            <div class="field-row">
                <button
                    class="secondary"
                    :disabled="checking || working"
                    @click="checkFit"
                >
                    {{
                        checking
                            ? `Checking slide ${checkPage}…`
                            : "Check slide fit and split overflow"
                    }}</button><button
                    class="primary"
                    :disabled="!checked || working || checking"
                    @click="save"
                >
                    Save presentation
                </button>
            </div>
            <button
                v-if="checking"
                class="text-button"
                @click="checking = false"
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
    display: grid;
    gap: 16px;
    color: var(--ui-ink);
}
form,
.word-editor > div {
    display: grid;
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
