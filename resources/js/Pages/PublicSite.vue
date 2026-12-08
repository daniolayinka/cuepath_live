<script setup>
import { Head } from "@inertiajs/vue3";
import BrandLogo from "../Components/BrandLogo.vue";
import {
    ArrowRight,
    Music2,
    Layers,
    MonitorPlay,
    Smartphone,
    Check,
} from "lucide-vue-next";
defineProps({ page: String, appUrl: String, prices: Object });
const features = [
    {
        icon: Music2,
        title: "Keep the next song ready",
        text: "Build a searchable library, bookmark songs and prepare lyrics in slides. Song presentation is free.",
    },
    {
        icon: Layers,
        title: "One studio for your event",
        text: "Prepare names, excerpts, announcements, images, video and scrolling tickers in a focused workspace.",
    },
    {
        icon: MonitorPlay,
        title: "Preview. Then go live.",
        text: "Check your next cue before sending it to a projector or an OBS browser source. Keep preparation separate from the live screen.",
    },
    {
        icon: Smartphone,
        title: "Control from your phone",
        text: "Open the browser companion to select content, advance pages and send a quick announcement. No app download.",
    },
];
</script>
<template>
    <main class="public-site">
        <Head
            :title="
                page === 'features'
                    ? 'Features · CuePath'
                    : 'CuePath · From cue to screen'
            "
        />
        <a href="#main-content" class="public-skip">Skip to content</a>
        <header class="public-header">
            <a href="/" class="public-brand"
                ><BrandLogo /><strong>CuePath</strong></a
            >
            <nav aria-label="Public navigation">
                <a
                    href="/features"
                    :aria-current="page === 'features' ? 'page' : undefined"
                    >Features</a
                ><a href="/pricing">Pricing</a
                ><a :href="appUrl + '/login'">Sign in</a
                ><a class="public-button small" :href="appUrl + '/register'"
                    >Start free <ArrowRight :size="16"
                /></a>
            </nav>
        </header>
        <section id="main-content" class="public-hero">
            <div>
                <p class="eyebrow">FROM CUE TO SCREEN.</p>
                <h1>
                    {{
                        page === "features"
                            ? "A clear path to your live screen."
                            : "Your next moment. Ready to go live."
                    }}
                </h1>
                <p class="hero-copy">
                    Prepare songs and visuals, preview every cue, and bring your
                    message to the screen with confidence.
                </p>
                <div class="hero-actions">
                    <a class="public-button" :href="appUrl + '/register'"
                        >Create your free account <ArrowRight :size="18" /></a
                    ><a href="/pricing">Explore plans →</a>
                </div>
                <p class="hero-note">
                    Free song presentation · Browser-based studio · OBS &
                    projector output
                </p>
            </div>
            <div
                class="public-demo"
                aria-label="Illustration of preview and live workflow"
            >
                <div class="demo-bar">
                    <span>CuePath / Songs</span
                    ><span class="demo-status">● Ready</span>
                </div>
                <div class="demo-content">
                    <aside>
                        <strong>YOUR LIBRARY</strong><span>Sunday songs</span
                        ><span class="selected">Who is like unto thee</span
                        ><span>Way Maker</span
                        ><span>What A Beautiful Name</span>
                    </aside>
                    <div class="demo-screen">
                        <span class="demo-label">PREVIEW</span
                        ><strong>Who is like unto thee</strong
                        ><span>Prepare the next moment.</span>
                    </div>
                </div>
                <div class="demo-bottom">
                    <span>Preview first. You choose when it goes live.</span
                    ><strong>Send to Live →</strong>
                </div>
            </div>
        </section>
        <section class="public-features" aria-labelledby="feature-heading">
            <p class="eyebrow">BUILT AROUND YOUR NEXT CUE</p>
            <h2 id="feature-heading">
                Preparation and presentation, together.
            </h2>
            <div class="feature-grid">
                <article v-for="feature in features" :key="feature.title">
                    <component :is="feature.icon" :size="26" />
                    <h3>{{ feature.title }}</h3>
                    <p>{{ feature.text }}</p>
                </article>
            </div>
        </section>
        <section class="public-plans">
            <div>
                <p class="eyebrow">START WITH SONGS. GROW WITH YOUR TEAM.</p>
                <h2>A studio that fits your event.</h2>
                <p>
                    Use Songs for free. Paid adds the full studio, a shared
                    workspace with two additional team members and 2 GB of media
                    storage.
                </p>
            </div>
            <div class="plan-summary">
                <span>CuePath Paid</span
                ><strong>₦5,000 <small>/ month</small></strong>
                <p>or ₦50,000 for a year</p>
                <a href="/pricing" class="public-button"
                    >Compare plans <ArrowRight :size="18"
                /></a>
                <p class="renewal-note">
                    Renew manually. No automatic card debits.
                </p>
            </div>
        </section>
        <footer class="public-footer">
            <a href="/" class="public-brand"
                ><BrandLogo /><strong>CuePath</strong></a
            >
            <p>CuePath by Borderline Tech</p>
            <nav aria-label="Footer navigation">
                <a href="/features">Features</a><a href="/pricing">Pricing</a
                ><a :href="appUrl + '/login'">Open the app</a>
            </nav>
        </footer>
    </main>
</template>
<style scoped>
.public-site {
    --navy: #0f2b6a;
    --muted: #465783;
    --line: #8791c766;
    background: #f4f5fc;
    color: #111f49;
    min-height: 100dvh;
    font-family: Arial, sans-serif;
}
.public-site a {
    color: inherit;
    text-decoration: none;
}
.public-site a:focus-visible {
    outline: 3px solid #9db202;
    outline-offset: 5px;
}
.public-skip {
    position: absolute;
    top: -70px;
    left: 16px;
    background: #fff;
    padding: 12px;
    z-index: 2;
}
.public-skip:focus {
    top: 10px;
}
.public-header,
.public-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
    padding: 22px clamp(20px, 5vw, 90px);
    background: #fff;
    border-bottom: 1px solid var(--line);
}
.public-brand {
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 23px;
}
.public-brand :deep(img) {
    width: 35px;
    height: 39px;
}
.public-site nav {
    display: flex;
    align-items: center;
    gap: 28px;
    font-size: 14px;
}
.public-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 16px;
    background: var(--navy);
    color: #fff !important;
    border-radius: 9px;
    padding: 16px 20px;
    font-weight: 700;
}
.public-button:hover {
    background: #173d8f;
}
.public-button.small {
    padding: 11px 16px;
}
.public-hero {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 56px;
    align-items: center;
    max-width: 1440px;
    margin: auto;
    padding: 90px clamp(20px, 5vw, 90px);
}
.eyebrow {
    font-size: 11px;
    letter-spacing: 0.16em;
    font-weight: 700;
    color: var(--muted);
    margin: 0 0 20px;
}
.public-site h1 {
    font-size: clamp(36px, 4.1vw, 64px);
    line-height: 1.08;
    letter-spacing: -0.04em;
    margin: 0 0 24px;
}
.hero-copy {
    font-size: 18px;
    color: var(--muted);
    line-height: 1.65;
    max-width: 500px;
}
.hero-actions {
    display: flex;
    gap: 24px;
    align-items: center;
    margin: 28px 0;
}
.hero-note {
    font-size: 12px;
    color: var(--muted);
    line-height: 1.6;
}
.public-demo {
    background: #fff;
    border: 1px solid #8791c7;
    border-radius: 15px;
    box-shadow: 0 25px 70px #0f2b6a14;
    transform: rotate(-1deg);
    overflow: hidden;
}
.demo-bar,
.demo-bottom {
    padding: 17px;
    display: flex;
    justify-content: space-between;
    gap: 15px;
    font-size: 11px;
}
.demo-status {
    color: #536000;
}
.demo-content {
    display: grid;
    grid-template-columns: 1fr 2fr;
    gap: 12px;
    padding: 0 14px 14px;
}
.demo-content aside {
    display: flex;
    flex-direction: column;
    gap: 20px;
    font-size: 10px;
    padding: 15px 5px;
}
.demo-content aside strong {
    font-size: 8px;
    letter-spacing: 0.1em;
}
.demo-content .selected {
    background: #e3e7ff;
    padding: 12px 7px;
    border-left: 3px solid #9db202;
}
.demo-screen {
    position: relative;
    aspect-ratio: 16/10;
    border-radius: 6px;
    background: #08152e;
    color: #fff;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 15px;
    padding: 20px;
    text-align: center;
}
.demo-screen strong {
    font-size: clamp(14px, 1.6vw, 22px);
}
.demo-screen > span:last-child {
    color: #b5c536;
    font-size: 10px;
}
.demo-label {
    position: absolute;
    top: 15px;
    left: 15px;
    font-size: 8px;
    letter-spacing: 0.1em;
    color: #b8c4e7;
}
.demo-bottom {
    background: #edf0fa;
    align-items: center;
    font-size: 10px;
}
.demo-bottom strong {
    background: #9db202;
    padding: 10px;
    border-radius: 5px;
}
.public-features {
    max-width: 1440px;
    margin: auto;
    padding: 40px clamp(20px, 5vw, 90px) 80px;
}
.public-site h2 {
    font-size: clamp(27px, 3vw, 38px);
    letter-spacing: -0.03em;
    margin: 0 0 35px;
}
.feature-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
}
.feature-grid article {
    padding: 26px 22px;
    border: 1px solid var(--line);
    border-radius: 13px;
    background: #fff;
}
.feature-grid svg {
    color: #0f2b6a;
    margin-bottom: 12px;
}
.feature-grid h3 {
    font-size: 18px;
    line-height: 1.35;
}
.feature-grid p,
.public-plans p {
    line-height: 1.7;
    font-size: 14px;
    color: var(--muted);
}
.public-plans {
    padding: 55px clamp(20px, 8vw, 150px);
    background: #e5e9fb;
    display: grid;
    grid-template-columns: 1.2fr 1fr;
    gap: 80px;
    align-items: center;
}
.public-plans h2 {
    margin-bottom: 16px;
}
.plan-summary {
    background: #fff;
    border: 1px solid #8791c7;
    border-radius: 13px;
    padding: 30px;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 12px;
}
.plan-summary strong {
    font-size: 34px;
}
.plan-summary small {
    font-size: 14px;
    font-weight: 400;
}
.plan-summary p {
    margin: 0;
}
.plan-summary .renewal-note {
    font-size: 11px;
}
.public-footer {
    border-top: 1px solid var(--line);
    border-bottom: 0;
    font-size: 12px;
}
.public-footer p {
    color: var(--muted);
}
@media (max-width: 1050px) {
    .public-hero {
        gap: 25px;
    }
    .feature-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    .public-plans {
        gap: 35px;
    }
}
@media (max-width: 720px) {
    .public-header {
        padding: 18px;
        flex-wrap: wrap;
    }
    .public-site nav {
        gap: 15px;
        flex-wrap: wrap;
    }
    .public-hero {
        grid-template-columns: 1fr;
        padding-top: 50px;
    }
    .public-demo {
        transform: none;
        margin-top: 10px;
    }
    .public-plans {
        grid-template-columns: 1fr;
    }
    .public-footer {
        flex-wrap: wrap;
    }
    .hero-actions {
        align-items: flex-start;
        flex-direction: column;
    }
    .feature-grid {
        grid-template-columns: 1fr;
    }
}
</style>
