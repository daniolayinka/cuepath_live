<script setup>
import { computed } from "vue";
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
    <aside class="auth-product-story" aria-labelledby="auth-story-title">
        <p class="auth-eyebrow">
            <span aria-hidden="true"></span> BROWSER-BASED PRESENTATION STUDIO
        </p>
        <div class="auth-story-copy">
            <h2 id="auth-story-title">{{ story.heading }}</h2>
            <p>{{ story.text }}</p>
        </div>
        <figure class="auth-studio-figure">
            <img
                class="auth-studio-screen"
                :src="'/marketing/landing/studio-bible.jpg'"
                alt="CuePath studio with Scripture prepared in Preview while the current passage remains Live"
                width="1460"
                height="808"
                fetchpriority="high"
            />
            <figcaption>
                <span class="preview-dot" aria-hidden="true"></span> Prepare in
                Preview. Present on your terms.
            </figcaption>
        </figure>
        <div class="auth-story-bottom">
            <p>From cue to screen.</p>
            <span>YOUR CONTENT. YOUR TIMING.</span>
        </div>
    </aside>
</template>

<style scoped>
.auth-product-story {
    position: sticky;
    top: 0;
    height: 100dvh;
    min-height: 680px;
    padding: clamp(36px, 4vw, 66px);
    background: var(--cuepath-navy);
    color: var(--cuepath-white);
    display: flex;
    flex-direction: column;
    justify-content: center;
    overflow: hidden;
    min-width: 0;
    font-family: Inter, Arial, sans-serif;
}
.auth-eyebrow {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 10px;
    font-weight: 600;
    letter-spacing: 0.13em;
    color: var(--cuepath-on-brand-muted);
    margin: 0 0 32px;
}
.auth-eyebrow > span {
    width: 6px;
    height: 6px;
    flex: none;
    border-radius: 50%;
    background: var(--cuepath-lime);
}
.auth-story-copy h2 {
    font:
        700 var(--cuepath-type-section)/1.17 "CuePath Display",
        sans-serif;
    letter-spacing: -0.025em;
    white-space: pre-line;
    margin: 0 0 22px;
}
.auth-story-copy > p {
    color: var(--cuepath-on-brand-muted);
    font-size: 15px;
    line-height: 1.8;
    max-width: 490px;
    margin: 0 0 36px;
}
.auth-studio-figure {
    margin: 0;
    width: 100%;
}
.auth-studio-screen {
    width: 100%;
    height: auto;
    display: block;
    border: 1px solid var(--cuepath-border-on-brand);
    border-radius: 10px;
    box-shadow: 0 24px 50px var(--cuepath-shadow);
}
.auth-studio-figure figcaption {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 15px;
    color: var(--cuepath-on-brand-muted);
    font-size: 11px;
}
.preview-dot {
    width: 5px;
    height: 5px;
    background: var(--cuepath-lime);
    border-radius: 50%;
}
.auth-story-bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin-top: 42px;
    padding-top: 20px;
    border-top: 1px solid var(--cuepath-border-on-brand);
}
.auth-story-bottom p {
    margin: 0;
    font-size: 13px;
    color: var(--cuepath-on-brand-muted);
}
.auth-story-bottom > span {
    color: var(--cuepath-on-brand-muted);
    font-size: 9px;
    letter-spacing: 0.1em;
}
@media (min-width: 1500px) {
    .auth-studio-figure {
        max-width: 760px;
    }
}
@media (max-width: 1100px) {
    .auth-product-story {
        padding: 36px;
    }
    .auth-story-bottom > span {
        display: none;
    }
}
@media (max-width: 900px) {
    .auth-product-story {
        display: none;
    }
}
@media (max-height: 740px) and (min-width: 901px) {
    .auth-product-story {
        padding-top: 30px;
        padding-bottom: 30px;
        min-height: 630px;
    }
    .auth-eyebrow {
        margin-bottom: 22px;
    }
    .auth-story-copy h2 {
        font-size: var(--cuepath-type-section);
    }
    .auth-story-copy > p {
        margin-bottom: 24px;
    }
    .auth-story-bottom {
        margin-top: 24px;
    }
}
</style>
