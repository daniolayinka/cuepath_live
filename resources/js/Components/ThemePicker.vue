<script setup>
import { Check } from "lucide-vue-next";
defineProps({ modelValue: { type: String, default: "light" } });
const emit = defineEmits(["update:modelValue"]);
const themes = [
    { value: "light", label: "Light" },
    { value: "dark", label: "Dark" },
    { value: "aurora", label: "Aurora" },
];
</script>
<template>
    <div class="theme-picker" role="group" aria-label="Colour theme">
        <span class="theme-picker-label">Appearance</span>
        <button
            v-for="theme in themes"
            :key="theme.value"
            type="button"
            class="theme-choice"
            :aria-pressed="modelValue === theme.value"
            :aria-label="`Use ${theme.label} theme`"
            @click="emit('update:modelValue', theme.value)"
        >
            <span
                class="theme-swatch"
                :class="`theme-swatch-${theme.value}`"
                aria-hidden="true"
            ></span>
            <span>{{ theme.label }}</span>
            <Check
                v-if="modelValue === theme.value"
                :size="15"
                aria-hidden="true"
            />
        </button>
    </div>
</template>
<style scoped>
.theme-picker {
    display: grid;
    gap: 4px;
    padding: 8px;
}
.theme-picker-label {
    padding: 2px 6px 6px;
    font-size: 11px;
    font-weight: 600;
    color: var(--ui-muted);
}
.theme-choice {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    min-height: 40px;
    padding: 8px;
    border-radius: 7px;
    font-size: 13px;
    text-align: left;
    color: var(--ui-ink);
}
.theme-choice > svg {
    margin-left: auto;
}
.theme-swatch {
    width: 26px;
    height: 22px;
    flex: none;
    border: 1px solid #8791c7;
    border-radius: 5px;
}
.theme-swatch-light {
    background: linear-gradient(135deg, #fff 50%, #dde2ff 50%);
}
.theme-swatch-dark {
    background: linear-gradient(135deg, #0e1f43 50%, #20366b 50%);
}
.theme-swatch-aurora {
    background: #9bb202;
    border-left: 7px solid #0f2b6a;
    border-right: 4px solid #8791c7;
}
</style>
