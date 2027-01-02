<script setup>
import { ref, onMounted, onUnmounted, computed } from "vue";
import MainAudioReceiver from "./MainAudioReceiver.vue";
import LivePictureReceiver from "./LivePictureReceiver.vue";
import LiveInputPicture from "./LiveInputPicture.vue";
import MediaBackdrop from "./MediaBackdrop.vue";
import Graphic from "./Graphic.vue";
import TickerLayer from "./TickerLayer.vue";
const props = defineProps({
    localInput: Object,
    audio: Object,
    recordingMain: Function,
    recordingFeed: Function,
    receiveMain: { type: Boolean, default: true },
    localMonitor: Boolean,
    monitorPhoto: String,
    monitorInitials: String,
    localTransport: Boolean,
    mainAudioEndpoint: String,
    livePictureEndpoint: String,
    outputToken: String,
    snapshot: Object,
    ticker: Object,
    logoOverlay: Object,
    background: Object,
    prepared: Object,
    quiet: { type: Boolean, default: true },
    clockOffset: { type: Number, default: 0 },
    revision: [Number, String],
    fade: { type: Number, default: 300 },
    reduced: { type: Boolean, default: false },
    checker: Boolean,
    output: Boolean,
    fit: Boolean,
});
const emit = defineEmits(["photo-error", "media-metadata", "media-playback", "media-progress", "input-status"]);
const container = ref(null),
    scale = ref(1),
    offset = ref({ x: 0, y: 0 });
let observer;
onMounted(() => {
    observer = new ResizeObserver(([entry]) => {
        const { width, height } = entry.contentRect;
        const inset = props.localMonitor ? 3 : 0;
        scale.value =
            props.output || props.fit
                ? Math.max(0, Math.min((width - 2 * inset) / 1920, (height - 2 * inset) / 1080))
                : width / 1920;
        offset.value =
            props.output || props.fit
                ? {
                      x: (width - 1920 * scale.value) / 2,
                      y: (height - 1080 * scale.value) / 2,
                  }
                : { x: 0, y: 0 };
    });
    observer.observe(container.value);
});
onUnmounted(() => observer?.disconnect());
const tickerVisible = ref(true);
const overlayStyle = computed(() => {
    if (!props.logoOverlay?.enabled || !props.logoOverlay.url) return null;
    const [vertical, horizontal] = props.logoOverlay.corner.split("-");
    const move = props.logoOverlay.avoid_ticker && tickerVisible.value &&
        props.ticker?.config?.position === vertical;
    return { [move ? (vertical === "top" ? "bottom" : "top") : vertical]: "60px", [horizontal]: "72px" };
});
const empty = computed(() => !props.snapshot && !props.background && !props.ticker && !overlayStyle.value && !props.localInput);
const duration = computed(() => (props.reduced ? 0 : props.fade));
const programmeBackground = computed(() =>
    props.localMonitor && props.background
        ? { ...props.background, muted: false, volume: 1 }
        : props.audio &&
            ["video", "live_input"].includes(props.background?.kind)
          ? {
                ...props.background,
                muted:
                    !!props.background.muted || !!props.audio.programme_muted ||
                    (props.output && props.audio.main_sent === false),
                volume:
                    (props.background.volume ?? 1) *
                    (props.audio.programme_gain ?? 1),
            }
          : props.background,
);
const contentKey = computed(() =>
    props.revision === "preview" ? "preview" : JSON.stringify(props.snapshot),
);
</script>
<template>
    <div
        ref="container"
        class="graphic-stage"
        :class="{
            checker: checker && !fit,
            'output-stage': output,
            replacing: !!snapshot,
        }"
    >
        <div
            v-if="localMonitor"
            aria-hidden="true"
            class="monitor-bezel"
            :style="{
                left: `${offset.x}px`,
                top: `${offset.y}px`,
                width: `${1920 * scale}px`,
                height: `${1080 * scale}px`,
            }"
        />
        <div
            class="canvas"
            :class="{ checker: checker && !background?.opaque && fit }"
            :style="{
                backgroundColor: background?.opaque ? '#000' : undefined,
                transform: `scale(${scale})`,
                left: `${offset.x}px`,
                top: `${offset.y}px`,
                '--fade': `${duration}ms`,
            }"
        >
            <slot v-if="$slots.backdrop" name="backdrop" />
            <MediaBackdrop
                v-else-if="
                    (background && background.kind !== 'live_input') || prepared
                "
                :style="{
                    visibility: background?.hidden ? 'hidden' : undefined,
                }"
                :prepared="prepared"
                :output="output"
                :local-transport="localTransport"
                @progress="emit('media-progress', $event)"
                :background="
                    background?.kind === 'live_input'
                        ? null
                        : programmeBackground
                "
                :quiet="quiet"
                :cache-images="revision === 'preview'"
                :clock-offset="clockOffset"
                @metadata="emit('media-metadata', $event)"
                @playback="emit('media-playback', $event)"
            />
            <LivePictureReceiver
                :audience="output"
                :recording-feed="recordingFeed"
                v-if="!$slots.backdrop && background?.kind === 'live_input' && !localInput"
                :endpoint="
                    livePictureEndpoint ||
                    (outputToken ? `/output/${outputToken}/picture` : '')
                "
                :background="programmeBackground"
                :quiet="quiet"
                :clock-offset="clockOffset"
                :style="{
                    visibility: background.hidden ? 'hidden' : undefined,
                }"
            />
            <LiveInputPicture
                v-if="!$slots.backdrop && localInput"
                :input="localInput"
                :quiet="quiet || !!localInput.audioMuted"
                @status="emit('input-status', $event)"
            />
            <MainAudioReceiver
                :audience="output"
                :recording-main="recordingMain"
                v-if="
                    receiveMain &&
                    audio?.main_active &&
                    audio?.main_sent &&
                    !quiet &&
                    (mainAudioEndpoint || outputToken)
                "
                :endpoint="mainAudioEndpoint || `/output/${outputToken}/audio`"
                :audio="audio"
                :quiet="quiet"
                :clock-offset="clockOffset"
            />
            <div class="graphic-layer">
                <Transition name="graphic-fade" mode="in-out"
                    ><Graphic
                        v-if="snapshot"
                        :key="contentKey"
                        :snapshot="snapshot"
                /></Transition>
            </div>
            <TickerLayer
                v-if="ticker"
                @visibility="tickerVisible = $event"
                :ticker="ticker"
                :clock-offset="clockOffset"
                :reduced="reduced"
            />
            <img v-if="overlayStyle" class="studio-overlay-logo" :src="logoOverlay.url" :style="overlayStyle" alt="" />
            <div v-if="localMonitor && !output && empty" class="clear-monitor" role="img" aria-label="Output clear">
                <div class="clear-portrait" aria-hidden="true">
                    <img v-if="monitorPhoto" :src="monitorPhoto" alt="" referrerpolicy="no-referrer"
                        @error="emit('photo-error', $event.target.getAttribute('src'))" />
                    <span v-else>{{ monitorInitials }}</span>
                </div>
            </div>
        </div>
        <slot v-if="!output" name="controls" />
        <div
            v-if="empty && !localMonitor && !output"
            class="empty-stage"
        >
            <span>OUTPUT CLEAR</span><small>Your camera stays visible</small>
        </div>
    </div>
</template>

<style scoped>
.clear-monitor {
    position: absolute;
    inset: 0;
    display: grid;
    place-items: center;
    pointer-events: none;
    background: radial-gradient(ellipse at center, #eef1fbeb, #eef1fb30 68%);
}
.clear-portrait {
    width: 278px;
    aspect-ratio: 1;
    display: grid;
    place-items: center;
    overflow: hidden;
    border-radius: 50%;
    color: #fff;
    background: linear-gradient(145deg, #334e86, #14284e);
    font: 600 106px/1 system-ui, sans-serif;
    box-shadow: 0 0 0 9px #fff, 0 0 0 13px #425b8629, 0 18px 48px #14284e38;
}
.clear-portrait img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.monitor-bezel {
    position: absolute;
    outline: 3px solid var(--ui-muted);
    border-radius: 1px;
    pointer-events: none;
}
.studio-overlay-logo {
    position: absolute;
    z-index: 6;
    max-width: 220px;
    max-height: 120px;
    pointer-events: none;
}
.graphic-layer {
    pointer-events: none;
    position: absolute;
    inset: 0;
}
</style>
