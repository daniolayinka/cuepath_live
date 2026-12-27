<script setup>
import { computed } from "vue";

const props = defineProps({
    brand: Boolean,
    name: { type: String, required: true },
    variant: { type: String, default: "outline" },
    size: { type: Number, default: 24 },
});

// Only bundled, first-party vector artwork is inserted into the page.
const artwork = import.meta.glob("../../art/glyphs/*/*.svg", {
    eager: true,
    query: "?raw",
    import: "default",
});
const svg = computed(
    () => artwork[`../../art/glyphs/${props.variant}/${props.name}.svg`],
);
</script>

<template>
    <span
        v-if="svg"
        class="cuepath-glyph"
        :class="{ 'cuepath-glyph-brand': brand }"
        aria-hidden="true"
        :style="{ width: size + 'px', height: size + 'px' }"
        v-html="svg"
    />
</template>

<style scoped>
.cuepath-glyph {
    display: inline-flex;
    flex: 0 0 auto;
    vertical-align: middle;
}
.cuepath-glyph:not(.cuepath-glyph-brand) {
    --glyph-ink: currentColor;
    --glyph-detail: currentColor;
    --glyph-inset: none;
}
@media (forced-colors: active) {
    .cuepath-glyph-brand {
        --glyph-ink: CanvasText;
        --glyph-detail: CanvasText;
        --glyph-inset: none;
    }
}
.cuepath-glyph :deep(svg) {
    width: 100%;
    height: 100%;
}
</style>
