<script setup>
import { computed } from "vue";
import { tickerFinished } from "../lib/ticker";
import CuePathGlyph from "./CuePathGlyph.vue";
const props = defineProps({ ticker: Object, locked: Boolean, now: Number, command: Function });
const finished = computed(() => tickerFinished(props.ticker, props.now));
function change(action) {
    return props.command(action, { playback_id: props.ticker.playback_id });
}
</script>
<template>
    <section v-if="ticker" aria-label="Active ticker" class="active-ticker">
        <span><CuePathGlyph name="ticker" :size="16" /> {{ ticker.name }} · {{ finished ? "Finished" : ticker.playing ? "Playing" : "Paused" }}</span>
        <div>
            <button :disabled="locked || finished" @click="change(ticker.playing ? 'pause_ticker' : 'resume_ticker')">{{ ticker.playing ? 'Pause' : 'Resume' }}</button>
            <button :disabled="locked" @click="change('stop_ticker')">Stop ticker</button>
        </div>
    </section>
</template>
<style scoped>
.active-ticker,.active-ticker div,.active-ticker span { display:flex; align-items:center; flex-wrap:wrap; gap:6px; }
.active-ticker { justify-content:space-between; margin:8px 0; }
button { min-height:44px; background:var(--cp-soft,#1c3261); border:1px solid var(--cp-border,#5673a4); border-radius:6px; color:inherit; padding:6px 12px; }
button:disabled { opacity:.5; }
</style>
