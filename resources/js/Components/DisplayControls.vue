<script setup>
import CuePathGlyph from "./CuePathGlyph.vue";
import { inject } from "vue";
import { SlidersHorizontal, ChevronDown } from "lucide-vue-next";
import TypographyToolbar from "./TypographyToolbar.vue";
import StudioPopover from "./StudioPopover.vue";
import ScreenFormats from "./ScreenFormats.vue";
const props = defineProps({
    modelValue: Object,
    showLogo: Boolean,
    sharedBackground: Boolean,
    logos: { type: Array, default: () => [] },
    branding: { type: Object, default: () => ({}) },
    defaultAlign: { type: String, default: "center" },
    layoutControls: { type: Boolean, default: true },
    formats: { type: Boolean, default: true },
    disabled: Boolean,
});
const emit = defineEmits(["update:modelValue", "select-logo", "worship-background"]);
const workspaceLogoDisabled = inject("workspaceLogoDisabled", false);
function update(key, value) {
    if (props.sharedBackground && key === "background") {
        emit("worship-background", value);
        return;
    }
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
            <StudioPopover label="Appearance" button-class="appearance-toggle">
                <template #trigger
                    ><SlidersHorizontal :size="16" />Appearance<ChevronDown
                        :size="14"
                /></template>
                <div class="appearance-options">
                    <div class="field-row">
                        <strong>Appearance</strong
                        ><button
                            type="button"
                            class="text-button"
                            @click="
                                sharedBackground && update('background', branding.background || '#172239');
                                emit('update:modelValue', {
                                    ...modelValue,
                                    background:
                                        branding.background || '#172239',
                                    foreground:
                                        branding.foreground || '#FFFFFF',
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
                                ['background', sharedBackground ? 'Songs and Bible background' : 'Background'],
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
                    <label v-if="showLogo"
                        >Presentation logo<select
                            :disabled="workspaceLogoDisabled"
                            :value="branding.logo_id ?? ''"
                            @change="
                                emit(
                                    'select-logo',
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
            </StudioPopover>
        </div>
        <div v-if="layoutControls" class="display-layout">
            <ScreenFormats
                v-if="formats"
                compact
                :model-value="modelValue.layout || 'full'"
                @update:model-value="update('layout', $event)"
            />
            <button
                type="button"
                class="transparency-icon-toggle"
                aria-label="Transparent background"
                :title="
                    modelValue.transparent
                        ? 'Transparent background: on'
                        : 'Transparent background: off'
                "
                :aria-pressed="!!modelValue.transparent"
                @click="update('transparent', !modelValue.transparent)"
            >
                <CuePathGlyph name="transparency" :variant="modelValue.transparent ? 'solid' : 'outline'" :size="16" />
            </button>
        </div>
    </fieldset>
</template>

<style scoped>
.appearance-options {
    margin: 0;
    border: 0;
    padding: 0;
    max-height: none;
    overflow: visible;
}
.display-layout {
    flex-wrap: nowrap;
    gap: 8px;
}
.transparency-icon-toggle {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 32px;
    padding: 0;
    border: 1px solid var(--ui-border);
    border-radius: 5px;
    color: var(--ui-ink);
    background: var(--ui-panel);
    flex-shrink: 0;
}
.transparency-icon-toggle[aria-pressed="true"] {
    background: var(--ui-selected);
    border-color: var(--ui-focus);
}
.transparency-icon-toggle:focus-visible {
    outline: 2px solid var(--ui-focus);
    outline-offset: 2px;
}
</style>
