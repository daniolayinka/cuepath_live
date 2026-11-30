<script setup>
import { screenFormats } from "../lib/graphics";
defineProps({ modelValue: String });
const emit = defineEmits(["update:modelValue"]);
</script>
<template>
    <div role="group" aria-label="Screen format">
        <span class="field-title">Screen format</span>
        <div class="layout-options">
            <button
                v-for="[value, label] in screenFormats"
                :key="value"
                type="button"
                :class="{ chosen: modelValue === value }"
                :aria-pressed="modelValue === value"
                @click="emit('update:modelValue', value)"
            >
                <span class="layout-symbol" :class="value" aria-hidden="true"
                    ><i></i
                ></span>
                {{ label }}
            </button>
        </div>
    </div>
</template>
