<script setup>
import { GripVertical, ChevronUp, ChevronDown } from "lucide-vue-next";
defineProps({ index: Number, count: Number, disabled: Boolean, label: String });
const emit = defineEmits(["drag", "end", "move"]);
function start(event, index) {
    event.dataTransfer.effectAllowed = "move";
    event.dataTransfer.setData("text/plain", String(index));
    emit("drag", index);
}
</script>
<template>
    <span class="order-controls">
        <button
            type="button"
            class="drag-handle"
            :draggable="!disabled"
            :disabled="disabled"
            :aria-label="`Reorder ${label}`"
            title="Drag to reorder; Alt + Up or Down to move"
            @dragstart="start($event, index)"
            @dragend="emit('end')"
            @keydown.alt.up.prevent="index > 0 && emit('move', index - 1)"
            @keydown.alt.down.prevent="
                index < count - 1 && emit('move', index + 1)
            "
        >
            <GripVertical :size="15" />
        </button>
        <span class="order-steps"
            ><button
                type="button"
                :disabled="disabled || index === 0"
                :aria-label="`Move ${label} up`"
                @click="emit('move', index - 1)"
            >
                <ChevronUp :size="12" /></button
            ><button
                type="button"
                :disabled="disabled || index === count - 1"
                :aria-label="`Move ${label} down`"
                @click="emit('move', index + 1)"
            >
                <ChevronDown :size="12" /></button
        ></span>
    </span>
</template>
<style scoped>
.order-controls {
    display: flex;
    align-items: center;
    flex: none;
    color: #8a947e;
}
.drag-handle {
    padding: 3px;
    cursor: grab;
}
.drag-handle:active {
    cursor: grabbing;
}
.order-steps {
    display: flex;
    flex-direction: column;
}
.order-steps button {
    display: flex;
    padding: 1px;
    line-height: 1;
}
</style>
