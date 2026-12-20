<script setup>
import { onBeforeUnmount, ref, useId } from "vue";

const props = defineProps({
    label: { type: String, required: true },
    buttonClass: String,
    alignEnd: Boolean,
});
const id = useId();
const trigger = ref(null);
const panel = ref(null);
const open = ref(false);

function position() {
    const box = trigger.value.getBoundingClientRect();
    const menu = panel.value;
    const width = menu.offsetWidth;
    const inset = 8;
    const left = props.alignEnd ? box.right - width : box.left;
    menu.style.left =
        Math.max(inset, Math.min(left, window.innerWidth - width - inset)) +
        "px";
    const below = window.innerHeight - box.bottom - 2 * inset;
    const above = box.top - 2 * inset;
    const up = below < menu.scrollHeight && above > below;
    menu.style.maxHeight = Math.max(0, up ? above : below) + "px";
    menu.style.top =
        (up ? box.top - inset - menu.offsetHeight : box.bottom + inset) + "px";
}
function stopTracking() {
    window.removeEventListener("resize", position);
    window.removeEventListener("scroll", position, true);
}
function toggled(event) {
    open.value = event.newState === "open";
    stopTracking();
    if (open.value) {
        position();
        window.addEventListener("resize", position);
        window.addEventListener("scroll", position, true);
    }
}
onBeforeUnmount(stopTracking);
</script>
<template>
    <button
        ref="trigger"
        type="button"
        :class="buttonClass"
        :popovertarget="id"
        :aria-expanded="open"
        :aria-label="label"
        :title="label"
    >
        <slot name="trigger" />
    </button>
    <div
        :id="id"
        ref="panel"
        popover="auto"
        role="group"
        :aria-label="label"
        class="studio-popover"
        @toggle="toggled"
    >
        <slot />
    </div>
</template>
<style scoped>
.studio-popover {
    position: fixed;
    inset: auto;
    margin: 0;
    width: min(330px, calc(100vw - 16px));
    box-sizing: border-box;
    overflow: auto;
    padding: 12px;
    border: 1px solid var(--ui-border);
    border-radius: 8px;
    background: var(--ui-surface, #fff);
    color: var(--ui-ink);
    box-shadow: 0 6px 20px #0002;
}
</style>
