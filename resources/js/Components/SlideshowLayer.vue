<script setup>
import { ref, watch, onMounted, onBeforeUnmount } from "vue";
import { slideshowIndex } from "../lib/media";
const props = defineProps({
    background: Object,
    clockOffset: { type: Number, default: 0 },
});
const emit = defineEmits(["ready", "error"]);
const current = ref(null),
    failed = ref(false);
let timer,
    generation = 0,
    requested = "",
    cache = new Map();
function preload(slide) {
    if (!cache.has(slide.url))
        cache.set(
            slide.url,
            new Promise((resolve, reject) => {
                const image = new Image();
                image.onload = () => resolve(slide);
                image.onerror = () => {
                    cache.delete(slide.url);
                    reject(
                        Error(
                            "A slideshow image could not load. The current slide remains visible.",
                        ),
                    );
                };
                image.src = slide.url;
            }),
        );
    return cache.get(slide.url);
}
async function sync() {
    const bg = props.background,
        slides = bg?.metadata?.slides || [];
    if (!slides.length) return;
    const index = slideshowIndex(bg, Date.now() + props.clockOffset),
        slide = slides[index];
    if (requested === slide.url) return;
    requested = slide.url;
    const token = ++generation;
    try {
        await preload(slide);
        if (token !== generation) return;
        current.value = slide;
        failed.value = false;
        emit("ready");
        const upcoming = [slide];
        for (let offset = 1; offset <= 2; offset++) {
            const nextIndex = index + offset;
            if (nextIndex < slides.length || bg.loop)
                upcoming.push(slides[nextIndex % slides.length]);
        }
        const keep = new Set(upcoming.map((s) => s.url));
        for (const url of cache.keys()) if (!keep.has(url)) cache.delete(url);
        for (const next of upcoming.slice(1)) preload(next).catch(() => {});
    } catch (e) {
        if (token !== generation) return;
        failed.value = true;
        emit("error", e.message);
    }
}
function retry() {
    requested = "";
    void sync();
}
watch(
    () => props.background,
    () => sync(),
    { deep: true },
);
onMounted(() => {
    void sync();
    timer = setInterval(sync, 200);
});
onBeforeUnmount(() => {
    ++generation;
    clearInterval(timer);
    cache.clear();
});
</script>
<template>
    <div
        class="slideshow-layer"
        :class="{
            cover: background.fit === 'cover',
            fade: background.metadata?.transition === 'fade',
        }"
    >
        <Transition name="slide"
            ><img
                v-if="current"
                :key="current.url"
                :src="current.url"
                :alt="current.title"
        /></Transition>
        <button v-if="failed" class="slide-retry" @click="retry">
            Retry slide
        </button>
    </div>
</template>
<style scoped>
.slideshow-layer {
    position: absolute;
    inset: 0;
    background: #000;
}
img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: contain;
}
.cover img {
    object-fit: cover;
}
.fade .slide-enter-active,
.fade .slide-leave-active {
    transition: opacity 300ms ease;
}
.slide-enter-from,
.slide-leave-to {
    opacity: 0;
}
.slide-retry {
    position: absolute;
    bottom: 24px;
    right: 24px;
    background: #172239;
    color: white;
    padding: 12px;
    border: 1px solid #fff;
}
</style>
