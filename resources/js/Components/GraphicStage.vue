<script setup>
import { ref, onMounted, onUnmounted, computed } from "vue";
import Graphic from "./Graphic.vue";
const props = defineProps({
    snapshot: Object,
    revision: [Number, String],
    fade: { type: Number, default: 300 },
    reduced: { type: Boolean, default: false },
    checker: Boolean,
    output: Boolean,
});
const container = ref(null),
    scale = ref(1);
let observer;
onMounted(() => {
    observer = new ResizeObserver(
        ([entry]) => (scale.value = entry.contentRect.width / 1920),
    );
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
            checker: checker,
            'output-stage': output,
            replacing: !!snapshot,
        }"
    >
        <div
            class="canvas"
            :style="{ transform: `scale(${scale})`, '--fade': `${duration}ms` }"
        >
            <Transition name="graphic-fade" mode="in-out"
                ><Graphic
                    v-if="snapshot"
                    :key="contentKey"
                    :snapshot="snapshot"
            /></Transition>
        </div>
        <div v-if="!snapshot && !output" class="empty-stage">
            <span>OUTPUT CLEAR</span><small>Your camera stays visible</small>
        </div>
    </div>
</template>
