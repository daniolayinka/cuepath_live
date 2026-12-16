<script setup>
import { ref, onMounted, onBeforeUnmount, watch, nextTick } from "vue";
const props = defineProps({
    metadata: Object,
    page: { type: Number, default: 1 },
});
const emit = defineEmits(["ready"]);
const container = ref(null),
    scale = ref(1);
let observer;
onMounted(() => {
    observer = new ResizeObserver(([entry]) => {
        scale.value = Math.min(
            entry.contentRect.width / 1920,
            entry.contentRect.height / 1080,
        );
    });
    observer.observe(container.value);
    emit("ready");
});
watch(
    () => [props.page, props.metadata],
    async () => {
        await nextTick();
        emit("ready");
    },
);
onBeforeUnmount(() => observer?.disconnect());
</script>
<template>
    <div ref="container" class="document-page">
        <div
            class="document-sheet"
            :style="{
                transform: `translate(-50%, -50%) scale(${scale})`,
                fontSize: `${metadata?.font_size || 52}px`,
            }"
        >
            <pre>{{ metadata?.page_texts?.[page - 1] || "" }}</pre>
            <small>{{ page }} / {{ metadata?.pages || 1 }}</small>
        </div>
    </div>
</template>
<style scoped>
.document-page {
    width: 100%;
    height: 100%;
    position: relative;
    overflow: hidden;
    background: #fff;
}
.document-sheet {
    position: absolute;
    top: 50%;
    left: 50%;
    width: 1920px;
    height: 1080px;
    background: white;
    color: #10182a;
    padding: 100px;
    box-sizing: border-box;
    transform-origin: center;
}
.document-sheet pre {
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    margin: 0;
    font-family: Arial, Helvetica, sans-serif;
    line-height: 1.4;
    font-size: inherit;
    font-weight: 400;
    overflow: hidden;
    max-height: 880px;
}
.document-sheet small {
    position: absolute;
    bottom: 30px;
    right: 50px;
    font:
        22px Arial,
        sans-serif;
    color: #52627c;
}
</style>
