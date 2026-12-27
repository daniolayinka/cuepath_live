<script setup>
import { ref, watch } from "vue";

const props = defineProps({ stage: HTMLElement, background: Object });
const canvas = ref(null);

watch([canvas, () => props.stage], ([surface, stage], _, onCleanup) => {
    if (!surface || !stage) return;
    // Draw once from the existing Live player, including cross-origin video.
    // No pixel readback, extra decoder, or clock running in Preview.
    const events = ["loadeddata", "seeked", "timeupdate"];
    function stopWaiting() {
        for (const event of events) stage.removeEventListener(event, capture, true);
    }
    function capture() {
        const video = [...stage.querySelectorAll("video[data-playback-id]")].find(
            (node) => node.dataset.playbackId === String(props.background.playback_id),
        );
        if (!video || video.readyState < 2 || !video.videoWidth || video.seeking) return;
        surface.width = Math.min(960, video.videoWidth);
        surface.height = Math.max(1, Math.round(surface.width * video.videoHeight / video.videoWidth));
        surface.getContext("2d").drawImage(video, 0, 0, surface.width, surface.height);
        stopWaiting();
    }
    for (const event of events) stage.addEventListener(event, capture, true);
    onCleanup(stopWaiting);
    capture();
}, { flush: "post" });
</script>

<template>
    <img v-if="background.source === 'youtube' && background.metadata?.video_id"
        :src="`https://i.ytimg.com/vi/${encodeURIComponent(background.metadata.video_id)}/hqdefault.jpg`"
        class="video-still" :style="{ objectFit: background.fit }" alt="" />
    <canvas v-else ref="canvas" class="video-still" :style="{ objectFit: background.fit }" aria-hidden="true" />
</template>

<style scoped>
.video-still {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: contain;
    background: black;
}
</style>
