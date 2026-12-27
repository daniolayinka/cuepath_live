<script setup>
import CuePathGlyph from "./CuePathGlyph.vue";
import { screenFormats } from "../lib/graphics";
defineProps({ modelValue: String, compact: Boolean, disabled: Boolean });
const emit = defineEmits(["update:modelValue"]);
</script>
<template>
    <div role="group" aria-label="Screen format" :class="{ compact }">
        <span v-if="!compact" class="field-title">Screen format</span>
        <div class="layout-options">
            <button
                v-for="[value, label] in screenFormats"
                :key="value"
                type="button"
                :disabled="disabled"
                :class="{ chosen: modelValue === value }"
                :aria-pressed="modelValue === value"
                :aria-label="label"
                :title="label"
                @click="emit('update:modelValue', value)"
            >
                <CuePathGlyph :name="`layout_${value}`" :size="22" />
                <span v-if="!compact">{{ label }}</span>
            </button>
        </div>
    </div>
</template>

<style scoped>
.compact .layout-options {
    display: flex;
    gap: 6px;
    margin: 0;
}
.compact .layout-options button {
    width: 38px;
    height: 32px;
    padding: 0;
    justify-content: center;
    border-color: var(--ui-border);
    background: var(--ui-panel);
    color: var(--ui-ink);
}
.compact .layout-options button.chosen {
    background: var(--ui-selected);
    border-color: var(--ui-focus);
}
.compact button:focus-visible {
    outline: 2px solid var(--ui-focus);
    outline-offset: 2px;
}
</style>
