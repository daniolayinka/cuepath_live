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
const reverse = ref(false);
let displayedIndex = -1,
    displayedAnchor;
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
                image.onload = () => resolve(image.decode ? image.decode() : undefined);
                image.onerror = () => {
                    reject(
                        Error(
                            "A slideshow image could not load. The current slide remains visible.",
                        ),
                    );
                };
                image.src = slide.url;
            }).catch(error => {
                cache.delete(slide.url);
                throw error;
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
        const commanded =
            bg.anchor_at !== displayedAnchor && bg.page === index + 1;
        reverse.value =
            commanded && bg.slide_direction
                ? bg.slide_direction === "reverse"
                : !bg.playing && index < displayedIndex;
        displayedIndex = index;
        displayedAnchor = bg.anchor_at;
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
            [background.metadata?.transition || 'cut']: true,
            reverse,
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
    overflow: hidden;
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
.fade .slide-enter-from,
.zoom-dissolve .slide-enter-from {
    opacity: 0;
}
.fade .slide-enter-active, .zoom-dissolve .slide-enter-active {z-index:1;}
.zoom-dissolve .slide-enter-active,
.zoom-dissolve .slide-leave-active {
    transition:
        opacity 500ms ease,
        transform 500ms ease;
}
.zoom-dissolve .slide-enter-from {
    transform: scale(1.04);
}
.push {
    --entry: 100%;
    --exit: -100%;
}
.push.reverse {
    --entry: -100%;
    --exit: 100%;
}
.push .slide-enter-active,
.push .slide-leave-active {
    transition: transform 500ms ease;
}
.push .slide-enter-from {
    transform: translateX(var(--entry));
}
.push .slide-leave-to {
    transform: translateX(var(--exit));
}
@media (prefers-reduced-motion: reduce) {
    .slideshow-layer img {
        transition: none !important;
        transform: none !important;
    }
    .slideshow-layer img.slide-enter-from {
        opacity: 1;
    }
    .slideshow-layer img.slide-leave-active {
        visibility: hidden;
    }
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
