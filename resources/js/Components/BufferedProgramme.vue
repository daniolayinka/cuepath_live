<script setup>
import { ref, onMounted, onBeforeUnmount } from "vue";

const props = defineProps({ url: { type: String, required: true }, muted: Boolean });
const video = ref(null);
const blocked = ref(false);
function enablePlayback() {
    video.value
        ?.play()
        .then(() => {
            blocked.value = false;
        })
        .catch(() => {
            blocked.value = true;
        });
}
let player,
    disposed = false,
    retry;
onMounted(async () => {
    const { default: Hls } = await import("hls.js");
    if (disposed) return;
    if (Hls.isSupported()) {
        player = new Hls({
            lowLatencyMode: false,
            liveSyncDuration: 6,
            liveMaxLatencyDuration: 29,
            backBufferLength: 30,
        });
        player.on(Hls.Events.ERROR, (_, data) => {
            if (!data.fatal || disposed) return;
            clearTimeout(retry);
            retry = setTimeout(() => {
                if (data.type === Hls.ErrorTypes.MEDIA_ERROR)
                    player.recoverMediaError();
                else player.startLoad();
            }, 1000);
        });
        // A plain browser may require a gesture to hear the programme; OBS normally permits autoplay.
        player.on(Hls.Events.MANIFEST_PARSED, () =>
            video.value?.play().catch(() => {
                blocked.value = true;
            }),
        );
        player.loadSource(props.url);
        player.attachMedia(video.value);
    } else if (video.value.canPlayType("application/vnd.apple.mpegurl")) {
        video.value.src = props.url;
        video.value.addEventListener(
            "loadedmetadata",
            () => {
                const ranges = video.value?.seekable;
                if (ranges?.length)
                    video.value.currentTime = Math.max(
                        ranges.start(0),
                        ranges.end(ranges.length - 1) - 6,
                    );
            },
            { once: true },
        );
    }
});
onBeforeUnmount(() => {
    disposed = true;
    clearTimeout(retry);
    player?.destroy();
});
</script>

<template>
    <video
        ref="video"
        :muted="muted"
        autoplay
        playsinline
        class="buffered-programme"
        aria-label="Buffered programme"
        @playing="blocked = false"
    />
    <button v-if="blocked" class="play-buffer" @click="enablePlayback">
        Play programme
    </button>
</template>

<style scoped>
.play-buffer {
    position: absolute;
    inset: auto auto 1rem 1rem;
}
.buffered-programme {
    width: 100%;
    height: 100%;
    object-fit: contain;
    background: black;
}
</style>
