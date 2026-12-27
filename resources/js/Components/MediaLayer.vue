<script setup>
import {
    ref,
    computed,
    watch,
    onMounted,
    onBeforeUnmount,
    nextTick,
} from "vue";
import PdfPage from "./PdfPage.vue";
import DocumentPage from "./DocumentPage.vue";
import NativePresentation from "./NativePresentation.vue";
import SlideshowLayer from "./SlideshowLayer.vue";
import { loadYouTube, mediaPosition, shouldPlay } from "../lib/media";
const props = defineProps({
    background: Object,
    localTransport: Boolean,
    output: Boolean,
    quiet: { type: Boolean, default: true },
    clockOffset: { type: Number, default: 0 },
});
const emit = defineEmits([
    "ready",
    "error",
    "position",
    "progress",
    "pages",
    "metadata",
    "playback",
]);
const video = ref(null),
    iframe = ref(null),
    error = ref(""),
    audioBlocked = ref(false),
    retryKey = ref(0);
let player,
    hls,
    timer,
    generation = 0;
const youtube = computed(() => props.background?.source === "youtube");
const embedUrl = computed(() =>
    youtube.value
        ? `https://www.youtube-nocookie.com/embed/${props.background.metadata.video_id}?enablejsapi=1&origin=${encodeURIComponent(location.origin)}&playsinline=1&controls=0&rel=0&mute=1`
        : props.background?.url,
);
function presentationReady() {
    error.value = "";
    emit("ready");
}
function playback(status) {
    if (props.background?.kind === "video")
        emit("playback", { playback_id: props.background.playback_id, status });
}
function fail(message) {
    emit("progress", { status: "Failed", time: video.value?.currentTime || 0 });
    playback("unavailable");
    error.value = message;
    emit("error", message);
}
function syncYouTubeSound(target = player) {
    if (!target) return;
    const muted =
        props.quiet || !!props.background?.muted || audioBlocked.value;
    if (muted) {
        target.mute();
        target.setVolume(0);
    } else {
        target.setVolume(Math.round((props.background?.volume ?? 1) * 100));
        target.unMute();
    }
}
let lastAnchor, lastSession, lastPosition;
function nativeProgress(status) {
    const el = video.value;
    if (!el || props.output) return;
    const duration = Number.isFinite(el.duration) ? el.duration : 0;
    let buffered = 0;
    for (let i = 0; i < el.buffered.length; i++) {
        if (
            el.buffered.start(i) <= el.currentTime + 0.1 &&
            el.buffered.end(i) >= el.currentTime
        )
            buffered = el.buffered.end(i);
    }
    emit("progress", {
        time: el.currentTime,
        duration,
        buffered,
        status:
            typeof status === "string"
                ? status
                : el.error
                  ? "Failed"
                  : el.readyState < 2
                    ? "Preparing"
                    : el.ended
                      ? "Ended"
                      : el.paused
                        ? "Ready"
                        : el.readyState < 3
                          ? "Buffering"
                          : "Playing",
    });
}
async function sync() {
    const bg = props.background;
    if (!bg) return;
    const explicit =
        bg.anchor_at !== lastAnchor ||
        bg.playback_id !== lastSession ||
        bg.position !== lastPosition;
    const remember = () => {
        lastAnchor = bg.anchor_at;
        lastSession = bg.playback_id;
        lastPosition = bg.position;
    };
    const seekThreshold = explicit
        ? 0.05
        : props.localTransport
          ? Infinity
          : 1.25;
    if (youtube.value && player?.getCurrentTime) {
        try {
            syncYouTubeSound();
            const duration = player.getDuration();
            if (duration > 0)
                emit("metadata", {
                    id: bg.id,
                    duration: Math.round(duration * 100) / 100,
                });
            const position = mediaPosition(
                bg,
                Date.now() + props.clockOffset,
                duration,
            );
            if (Math.abs(player.getCurrentTime() - position) > seekThreshold)
                player.seekTo(position, true);
            shouldPlay(bg, position, duration)
                ? player.playVideo()
                : player.pauseVideo();
            emit("position", player.getCurrentTime());
            remember();
            const state = player.getPlayerState?.();
            emit("progress", {
                time: player.getCurrentTime(),
                duration,
                buffered: duration * (player.getVideoLoadedFraction?.() || 0),
                status: error.value
                    ? "Failed"
                    : state === 1
                      ? "Playing"
                      : state === 3
                        ? "Buffering"
                        : state === 0
                          ? "Ended"
                          : "Ready",
            });
            playback(
                error.value
                    ? "unavailable"
                    : state === 1
                      ? "playing"
                      : state === 0
                        ? "ended"
                        : state === 2
                          ? "paused"
                          : "unavailable",
            );
        } catch {}
    } else if (video.value?.readyState >= 1) {
        const el = video.value,
            duration = Number.isFinite(el.duration) ? el.duration : 0;
        const position = mediaPosition(
            bg,
            Date.now() + props.clockOffset,
            duration,
        );
        if (
            duration > 0 &&
            Math.abs(el.currentTime - position) > seekThreshold &&
            el.seekable.length
        )
            try {
                el.currentTime = position;
            } catch {}
        if (el.seekable.length) remember();
        el.loop = !!bg.loop;
        el.volume = bg.volume ?? 1;
        el.muted = props.quiet || !!bg.muted || audioBlocked.value;
        if (
            shouldPlay(
                bg,
                props.localTransport ? el.currentTime : position,
                duration,
            )
        ) {
            if (el.paused)
                try {
                    await el.play();
                } catch (e) {
                    if (video.value !== el || !props.background?.playing)
                        return;
                    if (e.name === "NotAllowedError") {
                        audioBlocked.value = true;
                        el.muted = true;
                        el.play().catch(() => {});
                    } else if (e.name !== "AbortError")
                        fail(
                            "Video playback failed. Check the source format and connection.",
                        );
                }
        } else if (!el.paused) el.pause();
        nativeProgress();
        emit("position", el.currentTime);
        playback(
            error.value || el.readyState < 3
                ? "unavailable"
                : el.ended
                  ? "ended"
                  : el.paused
                    ? "paused"
                    : "playing",
        );
    }
}
async function load() {
    const token = ++generation;
    player?.destroy();
    player = null;
    hls?.destroy();
    hls = null;
    error.value = "";
    audioBlocked.value = false;
    await nextTick();
    const bg = props.background;
    if (!bg || token !== generation) return;
    if (youtube.value) {
        try {
            const YT = await loadYouTube();
            if (token !== generation || !iframe.value) return;
            player = new YT.Player(iframe.value, {
                events: {
                    onReady: (event) => {
                        if (token !== generation) return;
                        syncYouTubeSound(event.target);
                        emit("ready");
                        sync();
                    },
                    onStateChange: (event) => {
                        if (token === generation)
                            syncYouTubeSound(event.target);
                    },
                    onAutoplayBlocked: () => {
                        if (token !== generation || !props.background?.playing)
                            return;
                        audioBlocked.value = true;
                        player.mute();
                        player.playVideo();
                    },
                    onError: () =>
                        fail(
                            "YouTube refused playback. Check that the video allows embedding.",
                        ),
                },
            });
        } catch (e) {
            if (token === generation) fail(e.message);
        }
    } else if (bg.kind === "video" && video.value) {
        const el = video.value;
        if (
            /\.m3u8(?:[?#]|$)/i.test(bg.url || "") ||
            bg.metadata?.stream_format === "hls"
        ) {
            if (el.canPlayType("application/vnd.apple.mpegurl"))
                el.src = bg.url;
            else
                try {
                    const { default: Hls } = await import("hls.js");
                    if (token !== generation) return;
                    if (!Hls.isSupported()) throw Error();
                    hls = new Hls({ maxBufferLength: 30 });
                    hls.on(Hls.Events.ERROR, (_, data) => {
                        if (data.fatal)
                            fail(
                                "The stream could not load. Check the link, access and CORS settings.",
                            );
                    });
                    hls.loadSource(bg.url);
                    hls.attachMedia(el);
                } catch {
                    fail("This browser could not open the HLS stream.");
                }
        } else el.src = bg.url;
        if (!hls) el.load();
    }
}
defineExpose({ retry: () => retryKey.value++ });
function enableAudio() {
    if (props.quiet) return;
    audioBlocked.value = false;
    if (video.value) {
        video.value.muted = !!props.background?.muted;
        if (props.background?.playing)
            video.value.play().catch((e) => {
                if (e.name !== "AbortError") fail(e.message);
            });
    }
    if (player) {
        syncYouTubeSound();
        if (props.background?.playing) player.playVideo();
    }
}
watch(
    [() => props.background?.id, () => props.background?.url, retryKey],
    load,
    { flush: "post" },
);
watch(
    () => props.background,
    () => sync(),
    { deep: true },
);
watch(
    () => props.quiet,
    (quiet) => {
        if (!quiet && !props.background?.muted) enableAudio();
        else sync();
    },
);
onMounted(() => {
    load();
    timer = setInterval(sync, 750);
});
onBeforeUnmount(() => {
    generation++;
    clearInterval(timer);
    if (video.value) {
        video.value.muted = true;
        video.value.pause();
        video.value.removeAttribute("src");
        video.value.load();
    }
    player?.destroy();
    hls?.destroy();
});
</script>
<template>
    <div
        v-if="background"
        class="media-layer"
        :class="{ 'media-cover': background.fit === 'cover' }"
    >
        <SlideshowLayer
            :key="background.id + retryKey"
            v-if="background.kind === 'slideshow'"
            :background="background"
            :clock-offset="clockOffset"
            @ready="emit('ready')"
            @error="emit('error', $event)"
        />
        <iframe
            v-else-if="youtube"
            :key="background.id + retryKey"
            ref="iframe"
            :src="embedUrl"
            title="Video background"
            allow="autoplay; encrypted-media; fullscreen"
            referrerpolicy="origin"
        ></iframe>
        <video
            v-else-if="background.kind === 'video'"
            ref="video"
            :data-playback-id="background.playback_id"
            :muted="quiet || !!background.muted || audioBlocked"
            playsinline
            preload="auto"
            @timeupdate="nativeProgress"
            @progress="nativeProgress"
            @seeked="nativeProgress"
            @playing="playback('playing')"
            @pause="playback(video?.ended ? 'ended' : 'paused')"
            @ended="playback('ended')"
            @waiting="
                nativeProgress('Buffering');
                playback('unavailable');
            "
            @stalled="
                nativeProgress('Buffering');
                playback('unavailable');
            "
            @loadeddata="emit('ready')"
            @loadedmetadata="
                emit('metadata', {
                    id: background.id,
                    duration: Math.round(video.duration * 100) / 100,
                });
                sync();
            "
            @error="
                fail(
                    'Video unavailable. Check its link, upload and browser-compatible codec.',
                )
            "
        ></video>
        <img
            :key="background.id + retryKey"
            v-else-if="background.kind === 'image'"
            :src="background.url"
            alt=""
            @load="emit('ready')"
            @error="fail('The background image could not load.')"
        />
        <NativePresentation
            :key="background.id + retryKey"
            v-else-if="background.kind === 'presentation'"
            :metadata="background.metadata"
            :page="background.page || 1"
            @ready="presentationReady"
            @error="fail"
        />
        <DocumentPage
            v-else-if="background.kind === 'docx'"
            :metadata="background.metadata"
            :page="background.page || 1"
            @ready="emit('ready')"
        />
        <PdfPage
            :key="background.id + retryKey"
            v-else-if="background.kind === 'pdf'"
            :url="background.url"
            :page="background.page || 1"
            @loaded="
                emit('metadata', { id: background.id, pages: $event.pages });
                emit('ready');
            "
            @error="fail"
        />
        <iframe
            v-else-if="background.kind === 'slides'"
            :key="background.id"
            :src="background.url"
            title="Presentation background"
            allowfullscreen
            @load="emit('ready')"
            referrerpolicy="origin"
        ></iframe>
        <button
            v-if="audioBlocked && !quiet && !background.muted"
            class="media-enable"
            @click="enableAudio"
        >
            Enable sound
        </button>
        <div v-if="error && !output" class="media-error" role="alert">
            <span>{{ error }}</span><button @click="retryKey++">
                Retry media
            </button>
        </div>
    </div>
</template>
<style scoped>
.media-layer {
    position: absolute;
    inset: 0;
    background: #000;
    overflow: hidden;
}
.media-layer video,
.media-layer img,
.media-layer iframe {
    width: 100%;
    height: 100%;
    object-fit: contain;
    border: 0;
    display: block;
}
.media-cover video,
.media-cover img {
    object-fit: cover;
}
.media-error {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    gap: 20px;
    padding: 60px;
    background: #111e;
    color: #fff;
    text-align: center;
    font:
        26px Arial,
        sans-serif;
}
.media-error button,
.media-enable {
    padding: 14px 22px;
    border: 1px solid #ffffff66;
    border-radius: 6px;
    background: #172239;
    color: #fff;
    font:
        18px Arial,
        sans-serif;
    cursor: pointer;
}
.media-enable {
    position: absolute;
    bottom: 20px;
    right: 20px;
    z-index: 3;
}
</style>
<style scoped>
.media-layer iframe {
    pointer-events: none;
}
</style>
