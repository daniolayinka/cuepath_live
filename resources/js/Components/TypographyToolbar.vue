<script setup>
import {
    Bold,
    Italic,
    AlignLeft,
    AlignCenter,
    AlignRight,
} from "lucide-vue-next";
const props = defineProps({
    modelValue: Object,
    defaultAlign: { type: String, default: "center" },
});
const emit = defineEmits(["update:modelValue"]);
function update(key, value) {
    emit("update:modelValue", { ...props.modelValue, [key]: value });
}
</script>
<template>
    <div class="typography-toolbar" role="group" aria-label="Text formatting">
        <label class="type-size"
            >Size<input
                type="number"
                min="30"
                max="110"
                :value="modelValue.font_size || 86"
                aria-label="Text size"
                @change="
                    update(
                        'font_size',
                        Math.min(
                            110,
                            Math.max(30, Number($event.target.value) || 86),
                        ),
                    )
                "
        /></label>
        <button
            type="button"
            aria-label="Bold"
            title="Bold"
            :aria-pressed="modelValue.bold !== false"
            @click="update('bold', modelValue.bold === false)"
        >
            <Bold :size="15" />
        </button>
        <button
            type="button"
            aria-label="Italic"
            title="Italic"
            :aria-pressed="!!modelValue.italic"
            @click="update('italic', !modelValue.italic)"
        >
            <Italic :size="15" />
        </button>
        <span class="type-divider"></span>
        <button
            v-for="[value, label, icon] in [
                ['left', 'Align left', AlignLeft],
                ['center', 'Align centre', AlignCenter],
                ['right', 'Align right', AlignRight],
            ]"
            :key="value"
            type="button"
            :aria-label="label"
            :title="label"
            :aria-pressed="(modelValue.text_align || defaultAlign) === value"
            @click="update('text_align', value)"
        >
            <component :is="icon" :size="15" />
        </button>
    </div>
</template>
