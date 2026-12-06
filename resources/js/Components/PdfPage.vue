<script setup>
import { ref, watch, onBeforeUnmount } from "vue";
import { acquirePdf } from "../lib/pdf";
const props = defineProps({
    url: String,
    page: { type: Number, default: 1 },
    thumbnail: Boolean,
});
const emit = defineEmits(["loaded", "error"]);
const canvas = ref(null),
    loading = ref(false),
    error = ref(""),
    hasFrame = ref(false);
let handle,
    documentUrl,
    renderTask,
    generation = 0;
watch(
    () => [props.url, props.page],
    async () => {
        const token = ++generation;
        renderTask?.cancel();
        if (documentUrl !== props.url) {
            handle?.release();
            handle = null;
            documentUrl = props.url;
            hasFrame.value = false;
        }
        error.value = "";
        loading.value = true;
        if (!props.url) {
            loading.value = false;
            return;
        }
        const resource = handle || acquirePdf(props.url);
        handle = resource;
        try {
            const doc = await resource.promise;
            if (token !== generation) return;
            emit("loaded", { pages: doc.numPages });
            if (props.page < 1 || props.page > doc.numPages)
                throw new Error("This PDF page is unavailable.");
            const page = await doc.getPage(props.page);
            if (token !== generation) return;
            const initial = page.getViewport({ scale: 1 });
            const max = props.thumbnail ? 260 : 1920;
            const viewport = page.getViewport({
                scale: Math.min(
                    max / initial.width,
                    (props.thumbnail ? 180 : 1080) / initial.height,
                ),
            });
            const frame = document.createElement("canvas");
            frame.width = viewport.width;
            frame.height = viewport.height;
            renderTask = page.render({
                canvasContext: frame.getContext("2d"),
                viewport,
            });
            await renderTask.promise;
            if (token !== generation) return;
            canvas.value.width = frame.width;
            canvas.value.height = frame.height;
            canvas.value.getContext("2d").drawImage(frame, 0, 0);
            hasFrame.value = true;
        } catch (e) {
            if (
                token === generation &&
                e.name !== "RenderingCancelledException"
            ) {
                error.value =
                    "Could not render this PDF. Check that it is a valid, unlocked PDF.";
                emit("error", error.value);
            }
        } finally {
            if (token === generation) loading.value = false;
        }
    },
    { immediate: true, flush: "post" },
);
onBeforeUnmount(() => {
    generation++;
    renderTask?.cancel();
    handle?.release();
});
</script>
<template>
    <div class="pdf-page">
        <canvas ref="canvas" v-show="!error"></canvas
        ><span v-if="loading && !hasFrame" class="pdf-message"
            >Loading page…</span
        ><span v-if="error" class="pdf-message" role="alert">{{ error }}</span>
    </div>
</template>
<style scoped>
.pdf-page {
    width: 100%;
    height: 100%;
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #fff;
}
.pdf-page canvas {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
}
.pdf-message {
    position: absolute;
    inset: 0;
    display: grid;
    place-items: center;
    color: #56616b;
    background: #ffffffde;
    font:
        16px Arial,
        sans-serif;
    padding: 20px;
    text-align: center;
}
</style>
