<script setup>
import { computed, ref } from "vue";
import { Head } from "@inertiajs/vue3";
import { ArrowRight, Check, Menu, X, Play, ChevronDown } from "lucide-vue-next";
import BrandLogo from "../Components/BrandLogo.vue";
import PublicLanding from "../Components/PublicLanding.vue";
import PublicSeo from "../Components/PublicSeo.vue";
const props = defineProps({
    page: String,
    appUrl: String,
    prices: Object,
    defaultPaidPlan: Object,
    content: Object,
    seo: Object,
    faqs: { type: Array, default: () => [] },
    preview: Boolean,
});
const menuOpen = ref(false);
const annual = ref(false);
const activeScreen = ref(0);
const screens = [
    {
        label: "Excerpts",
        image: "/marketing/studio-excerpts.jpg",
        alt: "CuePath studio with the excerpt library, a demonstration quote, Preview and Live monitors",
        title: "Make the next moment your own.",
        text: "Choose an excerpt, check the layout and prepare your next cue while the current screen stays live.",
    },
    {
        label: "Lower thirds",
        image: "/marketing/studio-lower-thirds.jpg",
        alt: "CuePath lower thirds workspace previewing a demonstration speaker introduction",
        title: "Put a name to the moment.",
        text: "Keep speaker names and roles together in reusable groups. Preview each introduction before sending it to the audience.",
    },
    {
        label: "Documents",
        image: "/marketing/studio-documents.jpg",
        alt: "CuePath document workspace with a demonstration Word document, page thumbnails and output monitors",
        title: "Bring your documents to the screen.",
        text: "Present PDF and PowerPoint pages, or turn Word text into landscape slides. Browse the pages and choose what comes next.",
    },
];
function selectScreen(index, event) {
    activeScreen.value = (index + screens.length) % screens.length;
    event.currentTarget.parentElement.children[activeScreen.value].focus();
}
const price = computed(() =>
    new Intl.NumberFormat("en-NG", {
        style: "currency",
        currency: "NGN",
        maximumFractionDigits: 0,
    }).format(
        (props.prices?.[annual.value ? "annual" : "monthly"] ??
            (annual.value ? 5000000 : 500000)) / 100,
    ),
);
</script>

<template>
    <PublicLanding v-if="page !== 'features'" v-bind="$props" />
    <div v-else class="public-site">
        <PublicSeo :seo="seo" />
        <div
            v-if="preview"
            role="status"
            style="
                padding: 14px;
                text-align: center;
                background: #d4ef55;
                color: #171d35;
            "
        >
            Private preview · saved draft
        </div>
        <Head><link rel="stylesheet" href="/marketing/fonts.css" /></Head>
        <a class="public-skip" href="#main-content">Skip to content</a>
        <header class="public-header">
            <div class="public-container nav-inner">
                <a href="/" class="public-brand" aria-label="CuePath home"
                    ><BrandLogo /><strong>CuePath</strong></a
                >
                <nav class="desktop-navigation" aria-label="Public navigation">
                    <a href="#features">Features</a
                    ><a href="#how-it-works">How it works</a
                    ><a href="#pricing">Pricing</a><a href="/blog">Blog</a>
                </nav>
                <div class="nav-actions">
                    <a :href="'/start/login'">Sign in</a
                    ><a :href="'/start/register'" class="public-button compact"
                        >Start free</a
                    ><button
                        class="mobile-menu-toggle"
                        :aria-expanded="menuOpen"
                        aria-controls="mobile-navigation"
                        :aria-label="
                            menuOpen ? 'Close navigation' : 'Open navigation'
                        "
                        @click="menuOpen = !menuOpen"
                    >
                        <component :is="menuOpen ? X : Menu" :size="22" />
                    </button>
                </div>
            </div>
            <nav
                v-if="menuOpen"
                id="mobile-navigation"
                class="mobile-navigation"
                aria-label="Mobile navigation"
            >
                <a
                    v-for="[label, target] in [
                        ['Features', '#features'],
                        ['How it works', '#how-it-works'],
                        ['Pricing', '#pricing'],
                        ['Blog', '/blog'],
                    ]"
                    :key="target"
                    :href="target"
                    @click="menuOpen = false"
                    >{{ label }}</a
                >
            </nav>
        </header>
        <main id="main-content">
            <section class="public-hero">
                <div class="public-container">
                    <div class="hero-heading">
                        <div>
                            <p class="hero-pill">
                                <span></span> YOUR LIVE PRESENTATION STUDIO
                            </p>
                            <h1 style="white-space: pre-line">
                                {{
                                    content?.hero_title ||
                                    "From cue to screen.\nStay in control."
                                }}
                            </h1>
                            <p class="hero-copy">
                                {{
                                    content?.hero_description ||
                                    "Prepare songs, slides and media. Preview every moment, then send it live—from your computer or phone."
                                }}
                            </p>
                            <div class="hero-actions">
                                <a class="public-button" href="/start/register"
                                    >Start free <ArrowRight :size="17"
                                /></a>
                                <a class="hero-secondary" href="#how-it-works"
                                    ><Play :size="16" /> See how it works</a
                                >
                            </div>
                            <p class="hero-footnote">
                                Free for song presentation · Works in your
                                browser
                            </p>
                        </div>
                        <div class="hero-side-note">
                            <span class="note-rule"></span>
                            <p>
                                A little preparation.<br />A smoother live
                                moment.
                            </p>
                            <span
                                >For worship, workshops<br />and everything on
                                your stage.</span
                            >
                        </div>
                    </div>
                    <figure class="studio-capture hero-capture">
                        <img
                            :src="'/marketing/studio-excerpts.jpg'"
                            :alt="screens[0].alt"
                            width="1460"
                            height="808"
                            fetchpriority="high"
                        />
                        <figcaption>
                            <span><i></i> Inside CuePath</span
                            ><span
                                >Your library. Your preview. Your live
                                screen.</span
                            >
                        </figcaption>
                    </figure>
                </div>
            </section>
            <section
                id="how-it-works"
                class="workflow public-container section-space"
            >
                <div class="section-heading-row">
                    <div>
                        <p class="public-kicker">ONE WORKFLOW, EVERY MOMENT</p>
                        <h2>Ready before<br />the room is.</h2>
                    </div>
                    <p class="section-intro">
                        Keep your next cue separate from what your audience
                        sees. Prepare at your pace. Go live on your terms.
                    </p>
                </div>
                <div class="workflow-grid">
                    <article
                        v-for="(step, i) in [
                            {
                                title: 'Prepare your content',
                                text: 'Bring songs, speaker names, quotes and media together in one place.',
                            },
                            {
                                title: 'Preview the next cue',
                                text: 'Check your content and layout before the audience sees it.',
                            },
                            {
                                title: 'Send it live',
                                text: 'One deliberate action puts your selected cue on the audience screen.',
                            },
                        ]"
                        :key="step.title"
                    >
                        <span class="step-number">0{{ i + 1 }}</span>
                        <h3>{{ step.title }}</h3>
                        <p>{{ step.text }}</p>
                    </article>
                </div>
            </section>
            <section id="features" class="product-gallery chapter-tinted">
                <div class="public-container section-space">
                    <div class="section-heading-row">
                        <div>
                            <p class="public-kicker">A CLOSER LOOK</p>
                            <h2>
                                The tools behind<br />your next live moment.
                            </h2>
                        </div>
                        <p class="section-intro">
                            A single studio for your content and your output.
                            Explore actual screens from the working app.
                        </p>
                    </div>
                    <div
                        class="screen-tabs"
                        role="tablist"
                        aria-label="Explore studio screens"
                    >
                        <button
                            v-for="(screen, index) in screens"
                            :id="'screen-tab-' + index"
                            :key="screen.label"
                            role="tab"
                            :aria-selected="activeScreen === index"
                            aria-controls="studio-screen"
                            :tabindex="activeScreen === index ? 0 : -1"
                            @click="activeScreen = index"
                            @keydown.right.prevent="
                                selectScreen(activeScreen + 1, $event)
                            "
                            @keydown.left.prevent="
                                selectScreen(activeScreen - 1, $event)
                            "
                            @keydown.home.prevent="selectScreen(0, $event)"
                            @keydown.end.prevent="
                                selectScreen(screens.length - 1, $event)
                            "
                        >
                            {{ screen.label }}
                        </button>
                    </div>
                    <div
                        id="studio-screen"
                        role="tabpanel"
                        :aria-labelledby="'screen-tab-' + activeScreen"
                        tabindex="0"
                    >
                        <figure class="studio-capture">
                            <img
                                :src="screens[activeScreen].image"
                                :alt="screens[activeScreen].alt"
                                width="1460"
                                height="808"
                                loading="lazy"
                            />
                        </figure>
                        <div class="screen-description">
                            <h3>{{ screens[activeScreen].title }}</h3>
                            <p>{{ screens[activeScreen].text }}</p>
                        </div>
                    </div>
                    <div class="capability-grid">
                        <article>
                            <span>01 / WORSHIP</span>
                            <h3>Keep the words flowing.</h3>
                            <p>
                                A searchable song library, saved favourites and
                                numbered slides. Song presentation is free.
                            </p>
                        </article>
                        <article>
                            <span>02 / MEDIA</span>
                            <h3>Make space for more.</h3>
                            <p>
                                Bring video, images and slideshows into your
                                presentation, with a separate preview before you
                                send.
                            </p>
                        </article>
                        <article>
                            <span>03 / LIVE WORDS</span>
                            <h3>Let every message land.</h3>
                            <p>
                                Review transcribed paragraphs before displaying
                                them, and use a scrolling ticker for
                                announcements.
                            </p>
                        </article>
                    </div>
                </div>
            </section>
            <section class="companion-section public-container section-space">
                <div>
                    <p class="public-kicker">THE PHONE COMPANION</p>
                    <h2>Your next cue.<br />Within reach.</h2>
                    <p class="section-intro">
                        Keep the live screen in view while you move around the
                        room. Open your library, upload content and prepare a
                        quick announcement from your phone.
                    </p>
                    <a :href="appUrl + '/companion'" class="public-text-link"
                        >Open the companion <ArrowRight :size="17"
                    /></a>
                    <p class="companion-note">Included with Paid Studio.</p>
                </div>
                <figure class="real-companion">
                    <img
                        :src="'/marketing/companion-real.jpg'"
                        alt="Actual CuePath mobile companion showing the connected output, live document screen and presentation controls"
                        width="390"
                        height="844"
                        loading="lazy"
                    />
                </figure>
            </section>
            <section id="pricing" class="pricing-section chapter-tinted">
                <div class="public-container section-space">
                    <div class="pricing-heading">
                        <p class="public-kicker">SIMPLE, HONEST PRICING</p>
                        <h2>
                            Start free with Songs.<br />Grow into the full
                            studio.
                        </h2>
                        <div class="billing-toggle" aria-label="Billing period">
                            <button
                                :aria-pressed="!annual"
                                @click="annual = false"
                            >
                                Monthly</button
                            ><button
                                :aria-pressed="annual"
                                @click="annual = true"
                            >
                                Yearly
                                <small
                                    v-if="
                                        (prices?.monthly || 0) * 12 >
                                        (prices?.annual || 0)
                                    "
                                    >Save
                                    {{
                                        new Intl.NumberFormat("en-NG", {
                                            style: "currency",
                                            currency: "NGN",
                                            maximumFractionDigits: 0,
                                        }).format(
                                            ((prices?.monthly || 0) * 12 -
                                                (prices?.annual || 0)) /
                                                100,
                                        )
                                    }}</small
                                >
                            </button>
                        </div>
                    </div>
                    <div class="pricing-grid">
                        <article class="public-plan">
                            <h3>Free</h3>
                            <p class="plan-price">₦0</p>
                            <p>
                                Everything you need to present your song lyrics.
                            </p>
                            <ul>
                                <li>
                                    <Check :size="18" />Add, edit and present
                                    Songs
                                </li>
                                <li>
                                    <Check :size="18" />Preview and live song
                                    output
                                </li>
                                <li>
                                    <Check :size="18" />Other sections visible
                                    as inactive previews
                                </li>
                            </ul>
                            <a
                                :href="'/start/register'"
                                class="public-button secondary-button"
                                >Start free</a
                            >
                        </article>
                        <article class="public-plan paid-plan">
                            <div class="paid-plan-heading">
                                <h3>
                                    {{ defaultPaidPlan?.name || "Paid Studio" }}
                                </h3>
                                <span>Paid access</span>
                            </div>
                            <p class="plan-price">
                                {{ price
                                }}<small
                                    >/ {{ annual ? "year" : "month" }}</small
                                >
                            </p>
                            <p>
                                More ways to prepare, present and work together.
                            </p>
                            <ul>
                                <li>
                                    <Check :size="18" />Tools included in
                                    {{ defaultPaidPlan?.name || "Paid" }}
                                </li>
                                <li
                                    v-if="
                                        defaultPaidPlan?.features.includes(
                                            'companion',
                                        ) || !defaultPaidPlan
                                    "
                                >
                                    <Check :size="18" />Phone companion
                                </li>
                                <li>
                                    <Check :size="18" />{{
                                        (
                                            (defaultPaidPlan?.storage_bytes ||
                                                2000000000) / 1e9
                                        ).toFixed(0)
                                    }}
                                    GB of media storage
                                </li>
                                <li>
                                    <Check :size="18" />Owner plus
                                    {{
                                        defaultPaidPlan?.additional_members ?? 2
                                    }}
                                    additional teammates
                                </li>
                            </ul>
                            <a :href="'/start/billing'" class="public-button"
                                >Get Paid Studio <ArrowRight :size="17" /></a
                            ><small class="renewal-note"
                                >Renew manually. No automatic card
                                debits.</small
                            >
                        </article>
                    </div>
                    <a href="/pricing" class="pricing-details"
                        >View full plan details <ArrowRight :size="16"
                    /></a>
                </div>
            </section>
            <section
                v-if="faqs.length"
                id="faq"
                class="faq-section public-container section-space"
            >
                <h2>Frequently asked questions</h2>
                <div class="faq-list">
                    <details v-for="faq in faqs" :key="faq.id">
                        <summary>
                            {{ faq.title }}<ChevronDown :size="19" />
                        </summary>
                        <p style="white-space: pre-wrap">{{ faq.answer }}</p>
                    </details>
                </div>
            </section>
            <section class="closing-section">
                <div class="public-container">
                    <p class="public-kicker">FROM CUE TO SCREEN.</p>
                    <h2>Ready for your next live event?</h2>
                    <p>
                        Your content, your timing, your moment. Open CuePath and
                        prepare with confidence.
                    </p>
                    <a class="public-button" :href="'/start/register'"
                        >Start free <ArrowRight :size="18"
                    /></a>
                </div>
            </section>
        </main>
        <footer class="public-footer public-container">
            <div>
                <a href="/" class="public-brand"
                    ><BrandLogo /><strong>CuePath</strong></a
                >
                <p>From cue to screen.<br />By Borderline Tech.</p>
            </div>
            <nav aria-label="Product links">
                <strong>Product</strong><a href="#features">Features</a
                ><a href="#how-it-works">How it works</a
                ><a href="/pricing">Pricing</a>
            </nav>
            <nav aria-label="Help links">
                <strong>Help</strong
                ><a href="#faq">Frequently asked questions</a
                ><a :href="'/start/login'">Sign in</a
                ><a :href="appUrl + '/forgot-password'">Account recovery</a>
            </nav>
            <p class="footer-bottom">
                © {{ new Date().getFullYear() }} CuePath. All rights reserved.
            </p>
        </footer>
    </div>
</template>

<style scoped>
.public-site {
    --navy: #0f2b6a;
    --lime: #9db202;
    --lavender: #8791c7;
    --muted: #566078;
    --pale: #f2f3f9;
    color: #10204d;
    background: #fff;
    font:
        400 16px/1.65 Inter,
        Arial,
        sans-serif;
    min-height: 100dvh;
}
.public-site * {
    box-sizing: border-box;
}
.public-site a {
    color: inherit;
    text-decoration: none;
}
.public-site button {
    font-family: inherit;
    cursor: pointer;
}
.public-site :is(a, button, summary):focus-visible {
    outline: 3px solid #8791c7;
    outline-offset: 4px;
}
.public-site h1,
.public-site h2,
.public-site h3 {
    font-family: "Plus Jakarta Sans", sans-serif;
    letter-spacing: -0.035em;
    line-height: 1.25;
}
.public-site h2 {
    font-family: "CuePath Display", "Plus Jakarta Sans", sans-serif;
    font-weight: 700;
    letter-spacing: -0.015em;
    font-size: var(--cuepath-type-section);
    margin: 0 0 20px;
}
.public-site h3 {
    font-size: var(--cuepath-type-card-title);
    margin: 0 0 12px;
}
.public-site p {
    margin: 0 0 20px;
}
.public-container {
    max-width: 1280px;
    margin-inline: auto;
    padding-inline: 32px;
}
.section-space {
    padding-block: 90px;
}
.public-header {
    position: sticky;
    top: 0;
    z-index: 20;
    background: #fff;
    border-bottom: 1px solid #e0e3ef;
}
.nav-inner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 25px;
    min-height: 74px;
}
.public-brand {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    font:
        800 23px "Plus Jakarta Sans",
        sans-serif;
    white-space: nowrap;
}
.public-brand :deep(.brand-logo) {
    --brand-logo-size: 34px;
}
.desktop-navigation,
.nav-actions {
    display: flex;
    align-items: center;
    gap: 32px;
    font-size: 14px;
    font-weight: 500;
}
.public-header a:hover:not(.public-button) {
    color: #53600b;
}
.public-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: var(--cuepath-button-gap);
    background: var(--lime);
    color: #122040 !important;
    border: 1px solid transparent;
    border-radius: var(--cuepath-button-radius);
    padding: var(--cuepath-button-padding);
    font-weight: var(--cuepath-button-font-weight-primary);
    font-size: var(--cuepath-button-font-size);
    line-height: 1.4;
    min-height: var(--cuepath-button-height);
    transition:
        background 0.15s,
        transform 0.15s;
}
.public-button:hover {
    background: #b4ca0d;
    transform: translateY(-1px);
}
.public-button.compact {
    min-height: var(--cuepath-button-height);
    padding: var(--cuepath-button-padding);
}
.outline-light {
    background: transparent;
    border-color: #8791c780;
    color: #fff !important;
}
.outline-light:hover {
    background: #203e78;
}
.mobile-menu-toggle {
    display: none;
    border: 0;
    background: none;
    color: var(--navy);
    padding: 8px;
}
.mobile-navigation {
    display: flex;
    flex-direction: column;
    border-top: 1px solid #e0e3ef;
    padding: 10px 24px;
}
.mobile-navigation a {
    padding: 10px;
}
.public-skip {
    position: absolute;
    left: 20px;
    top: -70px;
    background: #fff;
    padding: 12px;
    z-index: 30;
}
.public-skip:focus {
    top: 10px;
}
.public-hero h1 {
    color: #fff;
}
.public-hero {
    padding: 68px 0 76px;
    background: var(--navy);
    color: #fff;
}
.hero-heading {
    max-width: 800px;
    text-align: center;
    margin: 0 auto 48px;
}
.hero-pill {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    border: 1px solid #8791c73d;
    background: #24376b;
    border-radius: 30px;
    padding: 5px 14px;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.025em;
    color: #d1d8f1;
}
.hero-pill span {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #b1c51b;
}
.public-site h1 {
    font-family: "CuePath Display", "Plus Jakarta Sans", sans-serif;
    font-weight: 700;
    font-size: var(--cuepath-type-page-title);
    line-height: 1.14;
    margin: 0 0 24px;
    letter-spacing: -0.015em;
}
.hero-copy {
    font-size: 18px;
    line-height: 1.75;
    color: #d0d8f0;
    max-width: 680px;
    margin: 0 auto 30px !important;
}
.hero-actions {
    display: flex;
    justify-content: center;
    gap: 18px;
    flex-wrap: wrap;
}
.public-kicker {
    font-size: 11px !important;
    font-weight: 700;
    letter-spacing: 0.09em;
    color: #667500 !important;
    text-transform: uppercase;
    margin-bottom: 14px !important;
}
.section-intro {
    max-width: 680px;
    color: var(--muted);
    font-size: 16px;
}
.workflow-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 24px;
    margin-top: 40px;
}
.workflow-grid article {
    background: var(--pale);
    border: 1px solid #e9eaf3;
    border-radius: 10px;
    padding: 28px;
}
.step-number {
    display: inline-grid;
    place-items: center;
    background: var(--navy);
    color: #fff;
    border-radius: 7px;
    width: 38px;
    height: 38px;
    font-weight: 700;
    margin-bottom: 22px;
}
.workflow-grid article:last-child .step-number {
    background: var(--lime);
    color: var(--navy);
}
.workflow-grid p {
    margin-bottom: 0;
    color: var(--muted);
    font-size: 14px;
}
.chapter-tinted {
    background: var(--pale);
}
.pricing-heading {
    text-align: center;
    max-width: 780px;
    margin: auto;
}
.billing-toggle {
    display: inline-flex;
    gap: 4px;
    padding: 4px;
    background: #e3e7f3;
    border-radius: 8px;
    margin: 10px auto 36px;
}
.billing-toggle button {
    border: 0;
    background: transparent;
    padding: 10px 17px;
    border-radius: 6px;
    font-weight: 600;
    color: #40527d;
    font-size: 13px;
}
.billing-toggle button[aria-pressed="true"] {
    background: #fff;
    color: var(--navy);
    box-shadow: 0 1px 4px #0f2b6a0d;
}
.billing-toggle small {
    font-size: 10px;
    margin-left: 5px;
    color: #596700;
}
.pricing-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 26px;
    max-width: 880px;
    margin: auto;
}
.public-plan {
    padding: 34px;
    background: #fff;
    border: 1px solid #e6e8f2;
    border-radius: 12px;
    display: flex;
    flex-direction: column;
}
.plan-price {
    font:
        700 var(--cuepath-type-price)/1.3 "Plus Jakarta Sans",
        sans-serif;
    letter-spacing: -0.04em;
    margin: 0 0 18px !important;
}
.plan-price small {
    font:
        400 14px Inter,
        sans-serif;
    letter-spacing: 0;
}
.public-plan > p:not(.plan-price) {
    font-size: 14px;
    color: var(--muted);
}
.public-plan ul {
    padding: 0;
    margin: 8px 0 28px;
    list-style: none;
    font-size: 13px;
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.public-plan li {
    display: flex;
    gap: 11px;
    align-items: flex-start;
}
.public-plan li svg {
    flex: none;
    color: #758600;
    margin-top: 2px;
}
.public-plan .public-button {
    margin-top: auto;
    width: 100%;
}
.secondary-button {
    background: #fff;
    border-color: #b8c0d5;
}
.secondary-button:hover {
    background: #eef0f8;
}
.paid-plan {
    background: var(--navy);
    color: #fff;
    border-color: var(--navy);
}
.paid-plan > p:not(.plan-price) {
    color: #d1d8eb;
}
.paid-plan li svg {
    color: #c3d43c;
}
.paid-plan-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.paid-plan-heading > span {
    background: var(--lime);
    color: var(--navy);
    border-radius: 20px;
    padding: 2px 9px;
    font-size: 10px;
    font-weight: 700;
}
.renewal-note {
    font-size: 10px;
    color: #d1d8eb;
    text-align: center;
    margin-top: 12px;
}
.pricing-details {
    display: flex;
    justify-content: center;
    margin-top: 25px;
}
.faq-section {
    max-width: 900px;
}
.faq-section > h2 {
    text-align: center;
}
.faq-list {
    margin-top: 35px;
}
.faq-list details {
    background: var(--pale);
    border: 1px solid #e8eaf2;
    border-radius: 10px;
    margin-bottom: 14px;
    padding: 22px;
}
.faq-list summary {
    display: flex;
    justify-content: space-between;
    gap: 16px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    list-style: none;
}
.faq-list summary::-webkit-details-marker {
    display: none;
}
.faq-list summary svg {
    flex: none;
    transition: transform 0.15s;
}
.faq-list details[open] summary svg {
    transform: rotate(180deg);
}
.faq-list p {
    font-size: 14px;
    color: var(--muted);
    margin: 15px 28px 0 0;
}
.closing-section {
    text-align: center;
    background: var(--navy);
    color: #fff;
    padding: 74px 24px;
}
.closing-section .public-kicker {
    color: #c0d441 !important;
}
.closing-section p {
    color: #d1d8eb;
    max-width: 640px;
    margin: 0 auto 28px;
}
.public-footer {
    display: grid;
    grid-template-columns: 2fr 1fr 1fr;
    gap: 55px;
    padding-block: 48px 22px;
    background: #fff;
}
.public-footer p {
    font-size: 13px;
    color: var(--muted);
    margin: 18px 0 0;
}
.public-footer nav {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 9px;
    font-size: 12px;
    color: var(--muted);
}
.public-footer nav strong {
    color: var(--navy);
    font-size: 13px;
    margin-bottom: 5px;
}
.public-footer a:hover {
    text-decoration: underline;
}
.footer-bottom {
    grid-column: 1/-1;
    border-top: 1px solid #edf0f6;
    padding-top: 20px;
    font-size: 11px !important;
    margin: 0 !important;
}
.public-site :is(#features, #how-it-works, #pricing, #faq) {
    scroll-margin-top: 85px;
}
@media (max-width: 1000px) {
    .public-container {
        padding-inline: 24px;
    }
    .desktop-navigation {
        gap: 20px;
    }
    .companion-section {
        gap: 35px;
    }
}
@media (max-width: 760px) {
    .desktop-navigation {
        display: none;
    }
    .mobile-menu-toggle {
        display: grid;
        place-items: center;
    }
    .nav-inner {
        min-height: 66px;
        gap: 12px;
    }
    .nav-actions {
        gap: 16px;
        font-size: 12px;
    }
    .public-brand {
        font-size: 21px;
    }
    .public-brand :deep(.brand-logo) {
        --brand-logo-size: 29px;
    }
    .public-button.compact {
        padding: 9px 12px;
        min-height: var(--cuepath-button-touch-size);
        font-size: 12px;
    }
    .public-hero {
        padding: 45px 0;
    }
    .public-site h1 {
        font-size: var(--cuepath-type-page-title);
    }
    .hero-copy {
        font-size: 16px;
    }
    .hero-heading {
        margin-bottom: 30px;
    }
    .workflow-grid {
        grid-template-columns: 1fr;
        gap: 15px;
    }
    .workflow-grid article {
        padding: 24px;
    }
    .step-number {
        margin-bottom: 15px;
    }
    .section-space {
        padding-block: 58px;
    }
    .companion-section {
        grid-template-columns: 1fr;
        gap: 30px;
    }
    .pricing-grid {
        grid-template-columns: 1fr;
        max-width: 500px;
    }
    .public-plan {
        padding: 28px;
    }
    .public-footer {
        grid-template-columns: 1fr 1fr;
        gap: 32px;
    }
    .public-footer > div {
        grid-column: 1/-1;
    }
    .closing-section {
        padding: 55px 10px;
    }
    .nav-actions > a:first-child {
        white-space: nowrap;
    }
}
@media (max-width: 390px) {
    .public-container {
        padding-inline: 18px;
    }
    .nav-actions {
        gap: 9px;
    }
    .nav-actions .public-button {
        padding: 9px;
    }
    .public-site h1 {
        font-size: var(--cuepath-type-page-title);
    }
    .hero-pill {
        font-size: 9px;
    }
    .public-button {
        padding: 13px 18px;
    }
}
.public-hero {
    background: #f0f2f8;
    color: var(--navy);
    padding: 66px 0 54px;
}
.public-hero h1 {
    color: var(--navy);
    font-size: var(--cuepath-type-page-title);
}
.hero-heading {
    display: grid;
    grid-template-columns: 1fr 260px;
    gap: 70px;
    max-width: none;
    text-align: left;
    align-items: center;
    margin-bottom: 46px;
}
.hero-pill {
    color: #4c5c7b;
    background: transparent;
    border: 0;
    padding: 0;
    font-size: 10px;
    letter-spacing: 0.12em;
}
.hero-copy {
    color: #566078;
    max-width: 640px;
    margin: 0 0 25px !important;
    font-size: 17px;
}
.hero-actions {
    justify-content: flex-start;
    gap: 26px;
    align-items: center;
}
.hero-secondary {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    font-size: 13px;
    font-weight: 600;
}
.hero-footnote {
    margin: 16px 0 0 !important;
    font-size: 11px;
    color: #626b80;
}
.hero-side-note {
    border-left: 1px solid #cdd2e2;
    padding-left: 30px;
}
.note-rule {
    display: block;
    width: 30px;
    height: 4px;
    background: var(--lime);
    margin-bottom: 23px;
}
.hero-side-note p {
    font-size: 20px;
    line-height: 1.5;
    font-weight: 600;
    letter-spacing: -0.04em;
}
.hero-side-note > span:last-child {
    color: #697187;
    font-size: 12px;
    line-height: 1.8;
}
.studio-capture {
    margin: 0;
    border: 1px solid #c9cede;
    border-radius: 12px;
    overflow: hidden;
    background: #fff;
    box-shadow: 0 20px 60px #16244d12;
}
.studio-capture img {
    width: 100%;
    height: auto;
    display: block;
}
.hero-capture {
    border: 7px solid #14234b;
}
.hero-capture figcaption {
    background: #14234b;
    color: #c9d2eb;
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 15px 8px;
    font-size: 11px;
}
.hero-capture figcaption > span:first-child {
    color: white;
    display: flex;
    align-items: center;
    gap: 8px;
}
.hero-capture i {
    width: 6px;
    height: 6px;
    background: #bfd337;
    border-radius: 50%;
}
.section-heading-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 55px;
    margin-bottom: 36px;
}
.section-heading-row h2 {
    margin-bottom: 0;
}
.section-heading-row .section-intro {
    max-width: 370px;
    margin-bottom: 0;
    font-size: 14px;
}
.workflow-grid {
    gap: 36px;
}
.workflow-grid article {
    background: white;
    padding: 26px 0 0;
    border: 0;
    border-top: 1px solid #d8ddeb;
    border-radius: 0;
}
.step-number {
    background: transparent;
    color: #73800e;
    width: auto;
    height: auto;
    font-size: 13px;
    margin-bottom: 18px;
}
.workflow-grid article:last-child .step-number {
    background: transparent;
    color: #73800e;
}
.workflow-grid h3 {
    font-size: var(--cuepath-type-card-title);
}
.product-gallery {
    background: #f5f6fa;
}
.screen-tabs {
    display: flex;
    gap: 6px;
    margin-bottom: 22px;
    border-bottom: 1px solid #d3d8e7;
}
.screen-tabs button {
    border: 0;
    border-bottom: 3px solid transparent;
    background: none;
    color: #667088;
    padding: 14px 22px;
    font-size: 13px;
    font-weight: 600;
}
.screen-tabs button[aria-selected="true"] {
    color: var(--navy);
    border-bottom-color: var(--lime);
}
.screen-description {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 45px;
    padding-block: 30px 45px;
}
.screen-description h3 {
    font-size: var(--cuepath-type-card-title);
}
.screen-description p {
    font-size: 14px;
    color: var(--muted);
    margin: 0;
}
.capability-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    border-top: 1px solid #d3d8e7;
    padding-top: 35px;
    gap: 40px;
}
.capability-grid span {
    font-size: 10px;
    letter-spacing: 0.1em;
    color: #67740e;
}
.capability-grid h3 {
    font-size: var(--cuepath-type-card-title);
    margin-top: 15px;
}
.capability-grid p {
    font-size: 13px;
    color: var(--muted);
    margin-bottom: 0;
}
.companion-section {
    display: grid;
    grid-template-columns: 1fr 1fr;
    align-items: center;
    gap: 90px;
}
.companion-section .section-intro {
    max-width: 430px;
}
.public-text-link {
    display: inline-flex;
    align-items: center;
    gap: 12px;
    font-size: 14px;
    font-weight: 600;
    border-bottom: 1px solid #a6b533;
    padding-bottom: 6px;
}
.companion-note {
    font-size: 11px;
    color: #6b7385;
    margin: 15px 0 0 !important;
}
.real-companion {
    margin: 0 auto;
    width: 270px;
    border: 7px solid #14234b;
    border-radius: 24px;
    overflow: hidden;
    box-shadow: 0 24px 50px #14234b20;
}
.real-companion img {
    display: block;
    width: 100%;
    height: auto;
}
@media (max-width: 900px) {
    .hero-heading {
        grid-template-columns: 1fr;
        gap: 0;
    }
    .hero-side-note {
        display: none;
    }
    .companion-section {
        gap: 40px;
    }
}
@media (max-width: 760px) {
    .public-hero {
        padding-top: 42px;
    }
    .hero-heading {
        margin-bottom: 32px;
    }
    .hero-copy {
        font-size: 15px;
    }
    .hero-capture {
        border-width: 4px;
        border-radius: 7px;
    }
    .hero-capture figcaption {
        font-size: 9px;
        padding: 9px;
    }
    .hero-capture figcaption > span:last-child {
        display: none;
    }
    .section-heading-row {
        display: block;
        margin-bottom: 25px;
    }
    .section-heading-row .section-intro {
        margin-top: 20px;
    }
    .workflow-grid {
        gap: 24px;
    }
    .workflow-grid article {
        padding: 20px 0 0;
    }
    .screen-description {
        grid-template-columns: 1fr;
        gap: 5px;
        padding-block: 23px 30px;
    }
    .screen-tabs button {
        padding: 12px 14px;
        font-size: 12px;
    }
    .capability-grid {
        grid-template-columns: 1fr;
        gap: 25px;
    }
    .companion-section {
        grid-template-columns: 1fr;
        gap: 35px;
    }
    .real-companion {
        width: 250px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .public-site * {
        animation: none !important;
        transition: none !important;
        scroll-behavior: auto !important;
    }
}
@media (pointer: coarse), (max-width: 600px) {
    .public-site .public-button {
        min-height: var(--cuepath-button-touch-size);
    }
}
</style>
