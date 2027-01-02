<script setup>
import { computed, onBeforeUnmount, ref } from "vue";
const props = defineProps({ deadline: Number, clockOffset: Number });
const now = ref(Date.now());
const seconds = computed(() => Math.min(5, Math.ceil((props.deadline - now.value - props.clockOffset) / 1000)));
const timer = setInterval(() => { now.value = Date.now(); }, 100);
onBeforeUnmount(() => clearInterval(timer));
</script>
<template>
    <div v-if="seconds > 0" class="receiver-countdown" role="status">Output closing in {{ seconds }}…</div>
</template>
<style scoped>
.receiver-countdown {
    position: absolute;
    z-index: 10;
    top: 6%;
    left: 50%;
    transform: translateX(-50%);
    padding: .5em 1em;
    border-radius: .5em;
    background: #101b30;
    color: white;
    font: 600 clamp(18px, 2.5vw, 56px)/1.3 system-ui, sans-serif;
    white-space: nowrap;
    pointer-events: none;
}
</style>
