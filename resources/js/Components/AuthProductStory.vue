<script setup>
import CuePathGlyph from "./CuePathGlyph.vue";
import { computed, ref } from "vue";
import {
    Camera,
    Link2,
    AudioLines,
    ArrowRight,
    Monitor,
} from "lucide-vue-next";
const props = defineProps({
    mode: { type: String, default: "login" },
    presentation: { type: Object, default: () => ({ images: {} }) },
});
const failed = ref({});
const imageFor = (key, fallback) => {
    const image = props.presentation?.images?.[key];
    return image?.url && !failed.value[image.url] ? image.url : fallback;
};
const altFor = (key, fallback) => {
    const image = props.presentation?.images?.[key];
    return image?.url && !failed.value[image.url]
        ? image.alt || fallback
        : fallback;
};
const motionPaused = ref(false);
const defaults = [
    {
        key: "scripture",
        glyph: "bible",
        label: "Scripture",
        image: "/marketing/landing/output-scripture.webp",
        alt: "A Scripture passage prepared for the audience screen",
    },
    {
        key: "lyrics",
        glyph: "song",
        label: "Lyrics",
        image: "/marketing/landing/studio-songs.webp",
        alt: "CuePath song library and lyrics ready in Preview",
    },
    {
        key: "live_graphics",
        glyph: "lower_third",
        label: "Live Graphics",
        image: "/marketing/landing/output-speaker.webp",
        alt: "A speaker name and role presented as a lower third",
    },
    {
        key: "transcription",
        glyph: "transcribe",
        label: "Live transcription",
        image: "/marketing/landing/studio-transcription.jpg",
        alt: "CuePath transcription audio setup and saved transcript",
    },
    {
        key: "capture_card",
        label: "Capture card",
        icon: Camera,
        source: "Camera / capture card",
        destination: "Live background",
        text: "Preview the picture. Keep your graphics above it.",
    },
    {
        key: "remote_link",
        label: "Remote link",
        icon: Link2,
        source: "VDO.Ninja receiver",
        destination: "Live background",
        text: "A supported remote receiver, ready for Preview.",
    },
    {
        key: "audio_input",
        label: "Audio input",
        icon: AudioLines,
        source: "Mic / sound card",
        destination: "Main audio",
        text: "Programme audio and local Listen stay separate.",
    },
];
const cards = computed(() =>
    defaults.map((card) => ({
        ...card,
        image: imageFor(card.key, card.image),
        alt: altFor(card.key, card.alt || `${card.label} in CuePath`),
    })),
);
const rows = computed(() => [
    cards.value.filter((_, index) => index % 2 === 0),
    cards.value.filter((_, index) => index % 2 === 1),
]);
const story = computed(
    () =>
        ({
            register: {
                heading: "Your next live\nmoment starts here.",
                text: "Start with Scripture for free. New workspaces can try the full Studio for two months without a card and choose whether to add Studio Live.",
            },
            forgot: {
                heading: "Back to your\nnext live moment.",
                text: "Your content and your workspace will be here when you return.",
            },
            reset: {
                heading: "A fresh start.\nThe same workspace.",
                text: "Choose a new password, then get back to preparing your next cue.",
            },
            verify: {
                heading: "One step closer\nto your next cue.",
                text: "Verify your email to continue setting up your presentation workspace.",
            },
            workspace: {
                heading: "A home for\nyour next live moment.",
                text: "Keep your songs, Scripture, graphics and media together in your own workspace.",
            },
        })[props.mode] ?? {
            heading: "Your live production studio, right in your browser.",
            text: "Switch cameras, mix audio and bring graphics, captions and media on screen as the event unfolds. Show your live output on a projector or bring it into OBS and other compatible production tools through a single URL.",
        },
);
</script>

<template>
    <aside
        class="auth-product-story"
        aria-labelledby="auth-story-title"
        :class="{ 'motion-paused': motionPaused }"
    >
        <div class="image-wall">
            <div
                v-for="(row, rowIndex) in rows"
                :key="rowIndex"
                class="image-rail"
            >
                <div
                    v-for="repeat in 2"
                    :key="repeat"
                    class="image-set"
                    :aria-hidden="repeat === 2 ? 'true' : undefined"
                >
                    <figure
                        v-for="card in row"
                        :key="card.key"
                        class="image-card"
                    >
                        <img
                            v-if="card.image"
                            :src="card.image"
                            :alt="repeat === 1 ? card.alt : ''"
                            width="1460"
                            height="808"
                            decoding="async"
                            @error="failed[card.image] = true"
                        />
                        <div v-else class="source-card">
                            <component
                                :is="card.icon"
                                :size="32"
                                aria-hidden="true"
                            />
                            <strong>{{ card.source }}</strong>
                            <span class="source-destination"
                                ><ArrowRight
                                    :size="14"
                                    aria-hidden="true"
                                /><Monitor :size="16" aria-hidden="true" />{{
                                    card.destination
                                }}</span
                            >
                            <p>{{ card.text }}</p>
                        </div>
                        <figcaption><CuePathGlyph v-if="card.glyph" :name="card.glyph" variant="solid" :size="16" />{{ card.label }}</figcaption>
                    </figure>
                </div>
            </div>
        </div>
        <div class="auth-story-top">
            <p class="auth-eyebrow">
                <span aria-hidden="true"></span> FROM CUE TO SCREEN.
            </p>
            <button
                type="button"
                class="motion-control"
                :aria-pressed="motionPaused"
                @click="motionPaused = !motionPaused"
            >
                {{ motionPaused ? "Play motion" : "Pause motion" }}
            </button>
        </div>
        <div class="auth-story-copy">
            <h2 id="auth-story-title">{{ story.heading }}</h2>
            <p>{{ story.text }}</p>
        </div>
    </aside>
</template>

<style scoped>
.auth-product-story {
    position: sticky;
    top: 0;
    height: 100dvh;
    min-width: 0;
    margin: 0;
    border-radius: 0;
    overflow: hidden;
    isolation: isolate;
    background: var(--cuepath-navy);
    color: var(--cuepath-white);
    font-family: Inter, Arial, sans-serif;
}
.auth-product-story::after {
    content: "";
    position: absolute;
    inset: 0;
    z-index: 1;
    pointer-events: none;
    background: linear-gradient(
        180deg,
        var(--cuepath-navy) 0%,
        transparent 22%,
        transparent 42%,
        var(--cuepath-navy) 88%
    );
}
.image-wall {
    position: absolute;
    top: 90px;
    left: -100px;
    display: flex;
    flex-direction: column;
    gap: 18px;
}
.image-rail {
    display: flex;
    width: max-content;
    animation: auth-pan 80s linear infinite;
}
.image-rail:nth-child(2) {
    animation-duration: 95s;
    animation-direction: reverse;
    margin-left: -150px;
}
.image-set {
    display: flex;
    gap: 18px;
    padding-right: 18px;
}
.image-card {
    flex: none;
    width: clamp(310px, 31vw, 450px);
    margin: 0;
    background: var(--cuepath-navy);
    border: 1px solid var(--cuepath-border-on-brand);
    border-radius: 0;
    overflow: hidden;
}
.image-card > img {
    display: block;
    width: 100%;
    height: auto;
    aspect-ratio: 1460 / 808;
    object-fit: contain;
}
.image-card figcaption {
    gap: 6px;
    display: flex;
    align-items: center;
    min-height: 34px;
    padding: 8px 14px;
    font-size: 11px;
    color: var(--cuepath-on-brand-muted);
}
.source-card {
    aspect-ratio: 1460 / 808;
    padding: 26px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 12px;
}
.source-card > svg {
    color: var(--cuepath-lime);
}
.source-card strong {
    font-size: 16px;
    font-weight: 500;
}
.source-destination {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    color: var(--cuepath-on-brand-muted);
}
.source-card p {
    margin: 0;
    font-size: 11px;
    line-height: 1.6;
    color: var(--cuepath-on-brand-muted);
    text-align: center;
}
.auth-story-top {
    position: absolute;
    inset: 32px 34px auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    z-index: 2;
}
.auth-eyebrow {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    font-size: 10px;
    font-weight: 600;
    letter-spacing: 0.13em;
}
.auth-eyebrow span {
    width: 6px;
    height: 6px;
    background: var(--cuepath-lime);
    border-radius: 50%;
}
.motion-control {
    min-height: var(--cuepath-button-height-sm);
    padding: var(--cuepath-button-padding-sm);
    border: 1px solid var(--cuepath-border-on-brand);
    border-radius: var(--cuepath-button-radius);
    background: var(--cuepath-navy);
    color: var(--cuepath-white);
    font:
        11px Inter,
        sans-serif;
    cursor: pointer;
}
.motion-control:focus-visible {
    outline: 3px solid var(--cuepath-lime);
    outline-offset: 3px;
}
.auth-story-copy {
    position: absolute;
    inset: auto clamp(28px, 4vw, 58px) 48px;
    z-index: 2;
}
.auth-story-copy h2 {
    margin: 0 0 16px;
    font:
        700 clamp(25px, 2.4vw, 34px)/1.2 "CuePath Display",
        sans-serif;
    white-space: pre-line;
    letter-spacing: -0.025em;
}
.auth-story-copy p {
    margin: 0;
    max-width: 500px;
    font-size: 14px;
    line-height: 1.75;
    color: var(--cuepath-on-brand-muted);
}
.motion-paused .image-rail,
.image-wall:hover .image-rail {
    animation-play-state: paused;
}
@keyframes auth-pan {
    to {
        transform: translateX(-50%);
    }
}
@media (max-height: 700px) {
    .image-wall {
        top: 78px;
    }
    .image-card {
        width: 340px;
    }
    .auth-story-copy {
        bottom: 28px;
    }
    .auth-story-copy h2 {
        font-size: 26px;
    }
}
@media (max-width: 900px) {
    .auth-product-story {
        display: none;
    }
}
@media (prefers-reduced-motion: reduce) {
    .image-rail {
        animation: none;
    }
    .motion-control {
        display: none;
    }
}
@media (pointer: coarse) {
    .motion-control {
        min-height: var(--cuepath-button-touch-size);
    }
}
</style>
