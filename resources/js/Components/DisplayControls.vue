<script setup>
import { ref } from "vue";
import { SlidersHorizontal, ChevronDown } from "lucide-vue-next";
import TypographyToolbar from "./TypographyToolbar.vue";
const props = defineProps({
    modelValue: Object,
    logos: { type: Array, default: () => [] },
    branding: { type: Object, default: () => ({}) },
    defaultAlign: { type: String, default: "center" },
    formats: { type: Boolean, default: true },
    disabled: Boolean,
});
const emit = defineEmits(["update:modelValue"]);
const expanded = ref(false);
function update(key, value) {
    emit("update:modelValue", { ...props.modelValue, [key]: value });
}
</script>
<template>
    <fieldset
        class="display-controls"
        :disabled="disabled"
        aria-label="Display controls"
    >
        <div class="display-toolbar">
            <TypographyToolbar
                :model-value="modelValue"
                :default-align="defaultAlign"
                @update:model-value="emit('update:modelValue', $event)"
            />
            <button
                type="button"
                class="appearance-toggle"
                :aria-expanded="expanded"
                @click="expanded = !expanded"
            >
                <SlidersHorizontal :size="16" />Appearance<ChevronDown
                    :size="14"
                />
            </button>
        </div>
        <div class="display-layout">
            <label v-if="formats" class="display-format"
                >Format<select
                    aria-label="Screen format"
                    :value="modelValue.layout || 'full'"
                    @change="update('layout', $event.target.value)"
                >
                    <option value="full">Fullscreen</option>
                    <option value="left">Left half</option>
                    <option value="right">Right half</option>
                    <option value="quarter">Lower quarter</option>
                </select></label
            >
            <label class="display-transparent"
                ><input
                    type="checkbox"
                    :checked="!!modelValue.transparent"
                    @change="update('transparent', $event.target.checked)"
                />Transparent background</label
            >
        </div>
        <div v-if="expanded" class="appearance-options">
            <div class="field-row">
                <strong>Appearance</strong
                ><button
                    type="button"
                    class="text-button"
                    @click="
                        emit('update:modelValue', {
                            ...modelValue,
                            background: branding.background || '#172239',
                            foreground: branding.foreground || '#FFFFFF',
                            accent: branding.accent || '#B89A5A',
                            logo_id: branding.logo_id || null,
                        })
                    "
                >
                    Use defaults
                </button>
            </div>
            <div class="colour-fields">
                <label
                    v-for="[field, title] in [
                        ['background', 'Background'],
                        ['foreground', 'Text'],
                        ['accent', 'Accent'],
                    ]"
                    :key="field"
                    ><span>{{ title }}</span>
                    <div class="colour-input">
                        <input
                            type="color"
                            :value="modelValue[field]"
                            :aria-label="`${title} colour`"
                            @input="update(field, $event.target.value)"
                        /><input
                            :value="modelValue[field]"
                            maxlength="7"
                            :aria-label="`${title} hex colour`"
                            @input="update(field, $event.target.value)"
                        /></div
                ></label>
            </div>
            <label
                >Logo<select
                    :value="modelValue.logo_id ?? ''"
                    @change="
                        update(
                            'logo_id',
                            $event.target.value === ''
                                ? null
                                : Number($event.target.value),
                        )
                    "
                >
                    <option value="">No logo</option>
                    <option
                        v-for="logo in logos"
                        :key="logo.id"
                        :value="logo.id"
                    >
                        {{ logo.name }}
                    </option>
                </select></label
            >
            <slot />
        </div>
    </fieldset>
</template>
