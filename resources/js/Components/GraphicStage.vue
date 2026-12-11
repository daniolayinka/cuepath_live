<script setup>
import { ref, onMounted, onUnmounted, computed } from "vue";
import MediaBackdrop from "./MediaBackdrop.vue";
import Graphic from "./Graphic.vue";
import TickerLayer from "./TickerLayer.vue";
const props = defineProps({
    snapshot: Object,
    ticker: Object,
    background: Object,
    prepared: Object,
    quiet: { type: Boolean, default: true },
    clockOffset: { type: Number, default: 0 },
    revision: [Number, String],
    fade: { type: Number, default: 300 },
    reduced: { type: Boolean, default: false },
    checker: Boolean,
    output: Boolean,
    fit: Boolean,
});
const emit = defineEmits(["media-metadata"]);
const container = ref(null),
    scale = ref(1),
    offset = ref({ x: 0, y: 0 });
let observer;
onMounted(() => {
    observer = new ResizeObserver(([entry]) => {
        const { width, height } = entry.contentRect;
        scale.value =
            props.output || props.fit
                ? Math.min(width / 1920, height / 1080)
                : width / 1920;
        offset.value =
            props.output || props.fit
                ? {
                      x: (width - 1920 * scale.value) / 2,
                      y: (height - 1080 * scale.value) / 2,
                  }
                : { x: 0, y: 0 };
    });
    observer.observe(container.value);
});
onUnmounted(() => observer?.disconnect());
const duration = computed(() => (props.reduced ? 0 : props.fade));
const contentKey = computed(() =>
    props.revision === "preview" ? "preview" : JSON.stringify(props.snapshot),
);
</script>
<template>
    <div
        ref="container"
        class="graphic-stage"
        :class="{
            checker: checker && !fit,
            'output-stage': output,
            replacing: !!snapshot,
        }"
    >
        <div
            class="canvas"
            :class="{ checker: checker && fit }"
            :style="{
                transform: `scale(${scale})`,
                left: `${offset.x}px`,
                top: `${offset.y}px`,
                '--fade': `${duration}ms`,
            }"
        >
            <MediaBackdrop
                v-if="background || prepared"
                :style="{
                    visibility: background?.hidden ? 'hidden' : undefined,
                }"
                :prepared="prepared"
                :background="background"
                :quiet="quiet"
                :cache-images="revision === 'preview'"
                :clock-offset="clockOffset"
                @metadata="emit('media-metadata', $event)"
            />
            <div class="graphic-layer">
                <Transition name="graphic-fade" mode="in-out"
                    ><Graphic
                        v-if="snapshot"
                        :key="contentKey"
                        :snapshot="snapshot"
                /></Transition>
            </div>
            <TickerLayer
                v-if="ticker"
                :ticker="ticker"
                :clock-offset="clockOffset"
                :reduced="reduced"
            />
        </div>
        <slot v-if="!output" name="controls" />
        <div
            v-if="!snapshot && !background && !ticker && !output"
            class="empty-stage"
        >
            <span>OUTPUT CLEAR</span><small>Your camera stays visible</small>
        </div>
    </div>
</template>

<style scoped>
.graphic-layer {
    pointer-events: none;
    position: absolute;
    inset: 0;
}
</style>
