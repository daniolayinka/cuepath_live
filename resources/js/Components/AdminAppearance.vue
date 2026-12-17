<script setup>
import { ref } from "vue";
import { Palette } from "lucide-vue-next";
import ThemePicker from "./ThemePicker.vue";
defineProps({ modelValue: String });
const emit = defineEmits(["update:modelValue"]);
const menu = ref(null);
function close() {
    if (!menu.value?.open) return;
    menu.value.open = false;
    menu.value.querySelector("summary")?.focus();
}
function select(value) {
    emit("update:modelValue", value);
    close();
}
</script>
<template>
    <details ref="menu" class="admin-appearance" @keydown.esc.prevent="close">
        <summary aria-label="Choose admin appearance">
            <Palette :size="16" aria-hidden="true" /> Appearance
        </summary>
        <div class="appearance-options">
            <ThemePicker
                :model-value="modelValue"
                @update:model-value="select"
            />
        </div>
    </details>
</template>
<style scoped>
.admin-appearance {
    --ui-ink: var(--ink);
    --ui-muted: var(--muted);
    position: relative;
    font-size: 12px;
    color: var(--ink);
}
summary {
    display: flex;
    align-items: center;
    gap: var(--cuepath-button-gap, 8px);
    min-height: var(--cuepath-button-height, 36px);
    padding: var(--cuepath-button-padding, 8px 16px);
    border: 1px solid var(--line, #9ca3bb);
    border-radius: var(--cuepath-button-radius, 5px);
    background: var(--paper);
    cursor: pointer;
    list-style: none;
    white-space: nowrap;
    font-size: var(--cuepath-button-font-size, 12px);
    font-weight: var(--cuepath-button-font-weight, 600);
    box-sizing: border-box;
}
summary::-webkit-details-marker {
    display: none;
}
.appearance-options {
    position: absolute;
    z-index: 50;
    right: 0;
    top: calc(100% + 8px);
    width: 210px;
    background: var(--paper);
    border: 1px solid var(--line, #9ca3bb);
    border-radius: 12px;
    box-shadow: 0 12px 32px #10152c25;
}
.appearance-options :deep(button) {
    background: transparent;
    border: 0;
    cursor: pointer;
    font-family: inherit;
}
.appearance-options :deep(button:hover),
.appearance-options :deep(button[aria-pressed="true"]) {
    background: var(--back, #8b87ea20);
}
summary:focus-visible,
.appearance-options :deep(button:focus-visible) {
    outline: 3px solid #8b87ea;
    outline-offset: 3px;
}

@media (pointer: coarse), (max-width: 600px) {
    summary {
        min-height: var(--cuepath-button-touch-size, 44px);
        min-width: var(--cuepath-button-touch-size, 44px);
    }
}
</style>
