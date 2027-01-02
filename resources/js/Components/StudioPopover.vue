<script setup>
import { X } from "lucide-vue-next";
import { onBeforeUnmount, onMounted, ref, useId } from "vue";

const props = defineProps({
    label: { type: String, required: true },
    buttonClass: String,
    alignEnd: Boolean,
    hover: Boolean,
    heading: Boolean,
    openOnHash: String,
});
const emit = defineEmits(["dismiss", "opened"]);
const id = useId();
const trigger = ref(null);
const panel = ref(null);
const open = ref(false);

function show() {
    panel.value.showPopover();
    panel.value.querySelector("select, button:not(.icon-button)")?.focus({ preventScroll: true });
}
defineExpose({ show });
onMounted(() => {
    if (props.openOnHash && location.hash === props.openOnHash) show();
});

let dismissTimer;
let hoverOpened = false;
function enter(event) {
    clearTimeout(dismissTimer);
    if (
        !props.hover ||
        event.pointerType !== "mouse" ||
        panel.value.matches(":popover-open")
    )
        return;
    panel.value.showPopover();
    hoverOpened = true;
}
function leave() {
    if (!hoverOpened) return;
    dismissTimer = setTimeout(() => {
        if (!panel.value?.contains(document.activeElement))
            panel.value?.hidePopover();
    }, 240);
}
function pin(event) {
    if (!hoverOpened) return;
    event.preventDefault();
    clearTimeout(dismissTimer);
    hoverOpened = false;
}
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
    if (!open.value) {
        hoverOpened = false;
        emit("dismiss");
    }
    if (open.value) {
        emit("opened");
        position();
        window.addEventListener("resize", position);
        window.addEventListener("scroll", position, true);
    }
}
onBeforeUnmount(() => {
    clearTimeout(dismissTimer);
    stopTracking();
});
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
        @pointerenter="enter"
        @pointerleave="leave"
        @click="pin"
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
        :class="{'control-panel': heading}"
        @pointerdown="hoverOpened = false"
        @toggle="toggled"
        @pointerenter="enter"
        @pointerleave="leave"
    >
        <header v-if="heading" class="control-heading"><strong>{{ label }}</strong><slot name="heading-actions" /><button type="button" class="icon-button" :aria-label="'Dismiss ' + label" @click="panel.hidePopover(); trigger.focus()"><X :size="18" /></button></header>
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
.control-panel { width:min(420px,calc(100vw - 16px)); padding:16px; }
.control-heading {display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid var(--ui-border);padding-bottom:10px;margin-bottom:12px;font-size:18px;}
.control-heading > strong {margin-inline-end:auto;}
.control-heading {gap:8px;}
.control-heading > .icon-button {width:32px;height:32px;}
.control-panel :deep(select), .control-panel :deep(input[type=text]), .control-panel :deep(input[readonly]) {box-sizing:border-box;width:100%;min-height:36px;border:1px solid var(--ui-border);border-radius:5px;background:var(--ui-panel);color:var(--ui-ink);padding:5px 9px;}
</style>
