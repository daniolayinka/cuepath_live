<script setup>
import { computed, ref } from "vue";
const motionPaused = ref(false);
const scenarios = [
    {
        image: "/marketing/landing/output-scripture.webp",
        label: "Scripture",
        alt: "A Scripture passage with its reference on the audience screen",
    },
    {
        image: "/marketing/landing/studio-songs.webp",
        label: "Lyrics",
        alt: "CuePath song library and lyrics ready to present",
    },
    {
        image: "/marketing/landing/output-speaker.webp",
        label: "Speaker graphics",
        alt: "A speaker name and role presented as a lower third",
    },
    {
        image: "/marketing/landing/output-excerpt.webp",
        label: "Excerpts",
        alt: "A quotation prepared for the audience screen",
    },
    {
        image: "/marketing/landing/studio-media.jpg",
        label: "Media",
        alt: "CuePath media library with video preview and playback controls",
    },
    {
        image: "/marketing/landing/studio-documents.webp",
        label: "Documents",
        alt: "A document prepared in the CuePath studio",
    },
];
const props = defineProps({ mode: { type: String, default: "login" } });
const story = computed(
    () =>
        ({
            register: {
                heading: "Your next live\nmoment starts here.",
                text: "Start with songs. Build your library. Prepare what comes next, on your own or with your team.",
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
            heading: "Prepare the next cue.\nKeep the moment steady.",
            text: "Scripture, lyrics, slides and speaker graphics. Preview privately, then send it live when you are ready.",
        },
);
</script>

<template>
    <aside
        class="auth-product-story"
        aria-labelledby="auth-story-title"
        :class="{ 'motion-paused': motionPaused }"
    >
        <div class="scenario-wall">
            <div v-for="column in 2" :key="column" class="scenario-column">
                <div
                    v-for="repeat in 2"
                    :key="repeat"
                    class="scenario-set"
                    :aria-hidden="repeat === 2 ? 'true' : undefined"
                >
                    <figure
                        v-for="scenario in scenarios.filter(
                            (_, index) => index % 2 === column - 1,
                        )"
                        :key="scenario.label"
                        class="scenario-card"
                    >
                        <img
                            :src="scenario.image"
                            :alt="repeat === 1 ? scenario.alt : ''"
                            width="1460"
                            height="808"
                            decoding="async"
                        />
                        <figcaption>{{ scenario.label }}</figcaption>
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
    top: 12px;
    height: calc(100dvh - 24px);
    margin: 12px 0 12px 12px;
    min-width: 0;
    overflow: hidden;
    border-radius: 18px;
    background: var(--cuepath-navy);
    color: var(--cuepath-white);
    isolation: isolate;
    font-family: Inter, Arial, sans-serif;
}
.auth-product-story::after {
    content: "";
    position: absolute;
    inset: 0;
    z-index: 1;
    background: linear-gradient(
        180deg,
        var(--cuepath-navy) 0%,
        transparent 24%,
        transparent 40%,
        var(--cuepath-navy) 85%
    );
    pointer-events: none;
}
.scenario-wall {
    position: absolute;
    inset: -22% -26% -30% -14%;
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
    transform: rotate(-14deg);
    z-index: 0;
}
.scenario-column {
    align-self: start;
    animation: scenario-drift 64s linear infinite;
}
.scenario-column:nth-child(2) {
    margin-top: -120px;
    animation-duration: 78s;
    animation-direction: reverse;
}
.scenario-set {
    display: grid;
    gap: 18px;
    padding-bottom: 18px;
}
.scenario-card {
    margin: 0;
    overflow: hidden;
    border: 1px solid var(--cuepath-border-on-brand);
    border-radius: 10px;
    background: var(--cuepath-navy);
    box-shadow: 0 12px 24px var(--cuepath-shadow);
}
.scenario-card img {
    display: block;
    width: 100%;
    height: auto;
    aspect-ratio: 1460 / 808;
    object-fit: contain;
}
.scenario-card figcaption {
    padding: 9px 14px;
    font-size: 11px;
    color: var(--cuepath-on-brand);
}
.auth-story-top {
    z-index: 2;
    position: absolute;
    inset: 28px 28px auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.auth-eyebrow {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    font-size: 10px;
    font-weight: 600;
    letter-spacing: 0.12em;
}
.auth-eyebrow span {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: var(--cuepath-lime);
}
.motion-control {
    border: 1px solid var(--cuepath-border-on-brand);
    border-radius: 30px;
    background: var(--cuepath-navy);
    color: var(--cuepath-white);
    font:
        11px Inter,
        sans-serif;
    min-height: 36px;
    padding: 8px 12px;
    cursor: pointer;
}
.motion-control:focus-visible {
    outline: 3px solid var(--cuepath-lime);
    outline-offset: 3px;
}
.auth-story-copy {
    z-index: 2;
    position: absolute;
    inset: auto clamp(28px, 4vw, 58px) 42px;
}
.auth-story-copy h2 {
    font:
        700 clamp(24px, 2.4vw, 34px)/1.2 "CuePath Display",
        sans-serif;
    letter-spacing: -0.025em;
    white-space: pre-line;
    margin: 0 0 14px;
}
.auth-story-copy > p {
    color: var(--cuepath-on-brand-muted);
    font-size: 14px;
    line-height: 1.7;
    max-width: 470px;
    margin: 0;
}
.motion-paused .scenario-column,
.auth-product-story:hover .scenario-column,
.auth-product-story:focus-within .scenario-column {
    animation-play-state: paused;
}
@keyframes scenario-drift {
    to {
        transform: translateY(-50%);
    }
}
@media (max-height: 700px) {
    .auth-story-copy {
        z-index: 2;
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
    .scenario-column {
        animation: none;
    }
    .motion-control {
        display: none;
    }
}
</style>
