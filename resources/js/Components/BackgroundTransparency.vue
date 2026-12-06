<script setup>
defineProps({ modelValue: Boolean });
const emit = defineEmits(["update:modelValue"]);
</script>
<template>
    <label class="transparency-toggle"
        ><input
            type="checkbox"
            :checked="modelValue"
            @change="emit('update:modelValue', $event.target.checked)"
        /><span
            >Transparent background<small
                >Keep the text position and show the video or image
                underneath.</small
            ></span
        ></label
    >
</template>
<style scoped>
.transparency-toggle {
    display: flex !important;
    align-items: flex-start;
    gap: 9px;
    padding: 12px 0;
    margin: 8px 0 16px !important;
    font:
        11px Arial,
        sans-serif;
    color: #4f5b5b;
}
.transparency-toggle input {
    width: 14px !important;
    height: 14px;
    margin: 0 !important;
    padding: 0 !important;
    flex: none;
    accent-color: #8b9b76;
}
.transparency-toggle span {
    line-height: 1.5;
}
.transparency-toggle small {
    display: block;
    font-size: 9px;
    color: #929989;
    margin-top: 4px;
}
</style>
