<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from "vue";
import {
    tickerText,
    tickerHeight,
    tickerX,
    tickerFinished,
} from "../lib/ticker";
const props = defineProps({
    ticker: Object,
    clockOffset: { type: Number, default: 0 },
    reduced: Boolean,
});
const emit = defineEmits(["visibility"]);
const line = ref(null),
    visible = ref(true);
let frame, previous;
const style = computed(() => ({
    height: `${tickerHeight(props.ticker)}px`,
    [props.ticker.config.position]: "0px",
    background: props.ticker.config.background,
    color: props.ticker.config.foreground,
    fontSize: `${props.ticker.config.font_size}px`,
    fontFamily: `"${props.ticker.config.font_family}", sans-serif`,
}));
function animate() {
    const ticker = props.ticker,
        now = Date.now() + props.clockOffset;
    const still = ticker.preview_static || props.reduced;
    const show = still || !tickerFinished(ticker, now);
    visible.value = show;
    if (show !== previous) {
        previous = show;
        emit("visibility", show);
    }
    if (line.value)
        line.value.style.transform = `translate3d(${still ? 36 : tickerX(ticker, now)}px,0,0)`;
    frame = requestAnimationFrame(animate);
}
onMounted(animate);
onBeforeUnmount(() => cancelAnimationFrame(frame));
</script>
<template>
    <div
        v-show="visible"
        class="ticker-layer"
        role="region"
        aria-label="Ticker"
        :data-playback-id="ticker.playback_id"
        :style="style"
    >
        <span ref="line" class="ticker-line">{{ tickerText(ticker) }}</span>
    </div>
</template>
<style scoped>
.ticker-layer {
    position: absolute;
    left: 0;
    right: 0;
    overflow: hidden;
    display: flex;
    align-items: center;
    z-index: 5;
    font-weight: 400;
    line-height: 1.4;
}
.ticker-line {
    display: block;
    flex: none;
    white-space: pre;
    will-change: transform;
}
</style>
