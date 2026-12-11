<script setup>
import { computed, ref } from "vue";
import { Head } from "@inertiajs/vue3";
import {
    ArrowRight,
    ArrowLeft,
    Check,
    Menu,
    X,
    Music2,
    Quote,
    Mic,
    Upload,
    Link as LinkIcon,
    Smartphone,
    FileText,
    Play,
    Monitor,
    ChevronDown,
} from "lucide-vue-next";
import BrandLogo from "../Components/BrandLogo.vue";
import MarketingOutput from "../Components/MarketingOutput.vue";
import MarketingStudioDemo from "../Components/MarketingStudioDemo.vue";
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
const menuOpen = ref(false),
    annual = ref(false),
    mediaTab = ref("Images"),
    documentPage = ref(0),
    selectedParagraph = ref(0);
const formats = [
    {
        id: "full",
        label: "Fullscreen",
        text: "Songs, slides and full-screen visuals.",
    },
    { id: "left", label: "Left half", text: "Keep your content on the left." },
    {
        id: "right",
        label: "Right half",
        text: "Leave the action visible on the left.",
    },
    {
        id: "quarter",
        label: "Lower quarter",
        text: "Names, lyrics and speaker titles.",
    },
];
const documentPages = [
    "A shared purpose.",
    "Bring people together.",
    "Make the next moment count.",
];
const paragraphs = [
    "Every meaningful change begins with a shared commitment.",
    "Welcome everyone to this afternoon’s community session.",
];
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
const features = [
    {
        id: "lower-thirds",
        kind: "speaker",
        label: "Lower thirds",
        title: "Introduce speakers without interrupting the stage.",
        text: "Display names and roles as a clear lower-third overlay. Keep your event, image or video visible behind the introduction.",
        note: "Amara Okafor — Event host",
    },
    {
        id: "excerpts",
        kind: "quote",
        label: "Excerpts",
        title: "Give your key statements room to land.",
        text: "Present quotations, readings and takeaways with optional attribution. Choose a full-screen or side-by-side layout to suit the moment.",
    },
    {
        id: "songs",
        kind: "song",
        label: "Songs",
        title: "Your lyrics, ready for the next verse.",
        text: "Keep a searchable song library, bookmark favourites and jump to a numbered slide. Preview first, then send it live when the moment is right.",
        note: "Song presentation is free.",
    },
    {
        id: "transcription",
        kind: "transcript",
        label: "Live transcription",
        title: "Capture the words. Choose what goes live.",
        text: "Select a microphone, review captured paragraphs and choose the words you want to display. You stay in control of what the audience sees.",
    },
    {
        id: "ticker",
        kind: "ticker",
        label: "Ticker",
        title: "Keep your announcements moving.",
        text: "Run scrolling notices over your presentation. The ticker sits on top of the full-size output, keeping your main content in place.",
    },
    {
        id: "media",
        kind: "media",
        label: "Video and images",
        title: "Bring your media into the moment.",
        text: "Upload video and images, add a supported video link, or group images into a slideshow. Prepare your media, check the preview and send it live.",
    },
    {
        id: "documents",
        kind: "document",
        label: "Documents into slides",
        title: "Your documents. Ready for the screen.",
        text: "Present PDF and PowerPoint pages, or turn DOCX text into clean, paginated landscape pages. Adjust the text size and navigate from your phone.",
        note: "DOCX imports text; original images and formatting are not preserved.",
    },
];
</script>

<template>
    <div class="public-site">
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
                        <p class="hero-pill">
                            <span></span> Browser-based live presentation studio
                        </p>
                        <h1 style="white-space: pre-line">
                            {{
                                content?.hero_title ||
                                "From cue to screen.\nStay in control."
                            }}
                        </h1>
                        <p class="hero-copy">
                            {{ content?.hero_description }}
                        </p>
                        <div class="hero-actions">
                            <a class="public-button" :href="'/start/register'"
                                >Start free <ArrowRight :size="17" /></a
                            ><a
                                class="public-button outline-light"
                                href="#how-it-works"
                                ><Play :size="16" /> See how it works</a
                            >
                        </div>
                    </div>
                    <MarketingStudioDemo />
                </div>
            </section>
            <section
                id="how-it-works"
                class="workflow public-container section-space"
            >
                <p class="public-kicker">YOUR NEXT CUE, ON YOUR TERMS</p>
                <h2>Prepare, preview, then send live.</h2>
                <p class="section-intro">
                    Get the next moment ready while the current one stays on
                    screen. You decide when it changes.
                </p>
                <div class="workflow-grid">
                    <article
                        v-for="(step, i) in [
                            {
                                title: 'Prepare',
                                text: 'Add your songs, documents and media. Organise your content before the event.',
                            },
                            {
                                title: 'Preview',
                                text: 'See the next slide or graphic before it reaches your audience.',
                            },
                            {
                                title: 'Live',
                                text: 'Send the selected cue to your screen at the right moment.',
                            },
                        ]"
                        :key="step.title"
                    >
                        <span class="step-number">{{ i + 1 }}</span>
                        <h3>{{ step.title }}</h3>
                        <p>{{ step.text }}</p>
                    </article>
                </div>
            </section>
            <div id="features">
                <section
                    v-for="(feature, index) in features"
                    :id="feature.id"
                    :key="feature.id"
                    class="feature-chapter"
                    :class="{ 'chapter-tinted': index % 2 === 1 }"
                >
                    <div
                        class="public-container feature-inner"
                        :class="{ 'feature-reversed': index % 2 === 1 }"
                    >
                        <div class="feature-copy">
                            <p class="public-kicker">
                                {{ String(index + 1).padStart(2, "0") }} /
                                {{ feature.label }}
                            </p>
                            <h2>{{ feature.title }}</h2>
                            <p>{{ feature.text }}</p>
                            <p v-if="feature.note" class="feature-note">
                                <Check :size="15" />{{ feature.note }}
                            </p>
                        </div>
                        <div class="feature-visual">
                            <template v-if="feature.kind === 'transcript'"
                                ><div class="transcript-demo">
                                    <div class="demo-section-heading">
                                        <span
                                            ><Mic :size="17" /> Event
                                            microphone</span
                                        ><span class="captured-label"
                                            >Captured paragraphs</span
                                        >
                                    </div>
                                    <button
                                        v-for="(paragraph, i) in paragraphs"
                                        :key="paragraph"
                                        :aria-pressed="selectedParagraph === i"
                                        @click="selectedParagraph = i"
                                    >
                                        {{ paragraph
                                        }}<Check
                                            v-if="selectedParagraph === i"
                                            :size="16"
                                        />
                                    </button>
                                    <p class="demo-caption">
                                        Select a paragraph to preview it.
                                    </p>
                                    <div
                                        class="paragraph-preview"
                                        aria-live="polite"
                                    >
                                        {{ paragraphs[selectedParagraph] }}
                                    </div>
                                </div></template
                            >
                            <template v-else-if="feature.kind === 'media'"
                                ><div class="media-demo">
                                    <div
                                        class="media-demo-tabs"
                                        aria-label="Media demonstration"
                                    >
                                        <button
                                            v-for="tab in [
                                                'Images',
                                                'Video links',
                                                'Slideshow',
                                            ]"
                                            :key="tab"
                                            :aria-pressed="mediaTab === tab"
                                            @click="mediaTab = tab"
                                        >
                                            {{ tab }}
                                        </button>
                                    </div>
                                    <div
                                        v-if="mediaTab === 'Video links'"
                                        class="video-url-demo"
                                    >
                                        <LinkIcon :size="16" /><span
                                            >https://example.com/event-video</span
                                        >
                                    </div>
                                    <MarketingOutput kind="media" />
                                    <p class="demo-caption">
                                        <Upload :size="14" />
                                        {{
                                            mediaTab === "Video links"
                                                ? "Add a supported video URL in your studio."
                                                : mediaTab === "Slideshow"
                                                  ? "Group images and set your slideshow playback."
                                                  : "Upload images and video from your computer or phone."
                                        }}
                                    </p>
                                </div></template
                            >
                            <template v-else-if="feature.kind === 'document'"
                                ><div class="document-demo">
                                    <div class="document-toolbar">
                                        <span
                                            ><FileText :size="15" /> Gathering
                                            notes.docx</span
                                        ><span
                                            >Page {{ documentPage + 1 }} of
                                            3</span
                                        >
                                    </div>
                                    <div
                                        class="document-page"
                                        aria-live="polite"
                                    >
                                        <small>COMMUNITY GATHERING</small>
                                        <h3>
                                            {{ documentPages[documentPage] }}
                                        </h3>
                                        <p>
                                            {{
                                                [
                                                    "Work together. Support each other. Make a positive impact.",
                                                    "Every voice has a place. Every contribution makes a difference.",
                                                    "Prepare with care. Share with confidence.",
                                                ][documentPage]
                                            }}
                                        </p>
                                    </div>
                                    <div class="document-controls">
                                        <span>Landscape text pages</span
                                        ><button
                                            aria-label="Previous document page"
                                            :disabled="documentPage === 0"
                                            @click="documentPage--"
                                        >
                                            <ArrowLeft :size="17" /></button
                                        ><button
                                            aria-label="Next document page"
                                            :disabled="documentPage === 2"
                                            @click="documentPage++"
                                        >
                                            <ArrowRight :size="17" />
                                        </button>
                                    </div>
                                </div>
                                <div class="file-types">
                                    <span>PDF</span><span>PPTX</span
                                    ><span>DOCX → text pages</span>
                                </div></template
                            >
                            <template v-else-if="feature.kind === 'quote'"
                                ><div class="excerpt-formats">
                                    <MarketingOutput
                                        kind="quote"
                                    /><MarketingOutput
                                        kind="quote"
                                        layout="left"
                                    /></div
                            ></template>
                            <MarketingOutput
                                v-else
                                :kind="feature.kind"
                                class="feature-output"
                            />
                        </div>
                    </div>
                </section>
            </div>
            <section class="format-section chapter-tinted">
                <div class="public-container section-space">
                    <p class="public-kicker">1920 × 1080 / 16:9 CANVAS</p>
                    <h2>Four formats. One full-size screen.</h2>
                    <p class="section-intro">
                        Give each moment the space it needs. Your content
                        changes position while the audience canvas stays intact.
                    </p>
                    <div class="format-grid">
                        <article v-for="format in formats" :key="format.id">
                            <MarketingOutput kind="quote" :layout="format.id" />
                            <h3>{{ format.label }}</h3>
                            <p>{{ format.text }}</p>
                        </article>
                    </div>
                </div>
            </section>
            <section class="companion-section public-container section-space">
                <div>
                    <p class="public-kicker">PHONE COMPANION</p>
                    <h2>Run the room<br />from your pocket.</h2>
                    <p class="section-intro">
                        Open content, upload a file, move between pages and send
                        a quick announcement. Sign in on your phone, or pair
                        with your workspace operator.
                    </p>
                    <a :href="appUrl + '/companion'" class="public-text-link"
                        >Open the companion <ArrowRight :size="17"
                    /></a>
                </div>
                <div class="companion-visual">
                    <img
                        :src="'/marketing/companion-phone.jpg'"
                        alt="CuePath phone companion with live-screen preview and large Previous and Next controls"
                        loading="lazy"
                        width="390"
                        height="844"
                    /><MarketingOutput kind="song" />
                </div>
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
    font-size: clamp(28px, 3vw, 40px);
    margin: 0 0 20px;
}
.public-site h3 {
    font-size: 21px;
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
    gap: 12px;
    background: var(--lime);
    color: #122040 !important;
    border: 1px solid transparent;
    border-radius: 8px;
    padding: 14px 26px;
    font-weight: 700;
    font-size: 14px;
    line-height: 1.4;
    min-height: 48px;
    transition:
        background 0.15s,
        transform 0.15s;
}
.public-button:hover {
    background: #b4ca0d;
    transform: translateY(-1px);
}
.public-button.compact {
    min-height: 40px;
    padding: 10px 20px;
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
    font-size: clamp(38px, 4.5vw, 60px);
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
.feature-chapter {
    scroll-margin-top: 90px;
}
.feature-inner {
    display: grid;
    grid-template-columns: 5fr 6fr;
    gap: 70px;
    align-items: center;
    padding-block: 80px;
    min-height: 430px;
}
.feature-copy > p:not(.public-kicker) {
    font-size: 15px;
    color: var(--muted);
    line-height: 1.8;
}
.feature-copy h2 {
    font-size: clamp(27px, 2.4vw, 35px);
}
.feature-reversed .feature-copy {
    order: 2;
}
.feature-reversed .feature-visual {
    order: 1;
}
.feature-visual {
    min-width: 0;
}
.feature-note {
    display: flex;
    gap: 8px;
    align-items: flex-start;
    background: #f0f2f8;
    border-radius: 6px;
    padding: 8px 12px;
    font-size: 12px !important;
    max-width: max-content;
    margin-top: 20px !important;
}
.feature-note svg {
    flex: none;
    margin-top: 3px;
    color: #687700;
}
.feature-output {
    border: 7px solid var(--navy);
    border-radius: 10px;
    box-shadow: 0 6px 14px #0f2b6a12;
}
.excerpt-formats {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}
.excerpt-formats > .marketing-output {
    border: 6px solid var(--navy);
    border-radius: 9px;
}
.transcript-demo,
.media-demo,
.document-demo {
    background: #fff;
    border: 1px solid #e0e3ee;
    border-radius: 12px;
    overflow: hidden;
    padding: 20px;
}
.demo-section-heading {
    display: flex;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
    font-size: 11px;
    color: #40527d;
    margin-bottom: 20px;
}
.demo-section-heading > span:first-child {
    display: flex;
    align-items: center;
    gap: 8px;
    font-weight: 600;
}
.captured-label {
    font-size: 10px;
    background: #f2f3f9;
    padding: 4px 7px;
    border-radius: 20px;
}
.transcript-demo > button {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    width: 100%;
    padding: 13px;
    border: 1px solid #e1e4ef;
    border-left: 3px solid transparent;
    background: #f5f6fb;
    text-align: left;
    color: #65708b;
    font-size: 13px;
    line-height: 1.6;
    margin-bottom: 10px;
    border-radius: 5px;
}
.transcript-demo > button[aria-pressed="true"] {
    border-left-color: var(--lime);
    color: var(--navy);
    background: #f3f5e9;
}
.transcript-demo > button svg {
    flex: none;
}
.demo-caption {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 12px 0 0 !important;
    font-size: 11px !important;
    color: #64708b !important;
}
.paragraph-preview {
    background: var(--navy);
    color: #fff;
    padding: 24px;
    margin-top: 15px;
    font-weight: 600;
    border-radius: 5px;
    min-height: 100px;
    display: grid;
    place-items: center;
    text-align: center;
}
.media-demo-tabs {
    display: flex;
    gap: 6px;
    margin-bottom: 16px;
}
.media-demo-tabs button {
    background: #f2f3f9;
    border: 1px solid #e4e6f0;
    border-radius: 6px;
    padding: 8px 12px;
    color: #40527d;
    font-size: 11px;
}
.media-demo-tabs button[aria-pressed="true"] {
    background: var(--navy);
    color: #fff;
}
.video-url-demo {
    display: flex;
    gap: 8px;
    align-items: center;
    font-size: 11px;
    padding: 10px;
    background: #f2f3f9;
    margin-bottom: 15px;
    overflow-wrap: anywhere;
}
.media-demo .marketing-output {
    border-radius: 5px;
}
.document-demo {
    padding: 0;
    border: 6px solid var(--navy);
}
.document-toolbar {
    display: flex;
    justify-content: space-between;
    padding: 13px 17px;
    font-size: 10px;
    border-bottom: 1px solid #edf0f6;
    color: #64708b;
}
.document-toolbar > span:first-child {
    display: flex;
    gap: 6px;
    align-items: center;
}
.document-page {
    aspect-ratio: 16/9;
    padding: 9%;
    display: flex;
    flex-direction: column;
    justify-content: center;
}
.document-page > small {
    font-size: 9px;
    letter-spacing: 0.1em;
    color: #6f7891;
    margin-bottom: 15px;
}
.document-page h3 {
    font-size: clamp(18px, 2vw, 27px);
}
.document-page > p {
    font-size: 14px;
    line-height: 1.8;
    margin: 0;
    max-width: 390px;
}
.document-controls {
    display: flex;
    gap: 7px;
    align-items: center;
    padding: 10px 16px;
    border-top: 1px solid #edf0f6;
    font-size: 10px;
    color: #64708b;
}
.document-controls > span {
    margin-right: auto;
}
.document-controls button {
    display: grid;
    place-items: center;
    padding: 8px;
    border: 0;
    border-radius: 5px;
    background: var(--lime);
    color: var(--navy);
}
.document-controls button:disabled {
    background: #f1f3f8;
    color: #9ca5ba;
    cursor: default;
}
.file-types {
    display: flex;
    gap: 7px;
    margin-top: 12px;
}
.file-types span {
    font-size: 10px;
    background: #e9ecf7;
    color: #40527d;
    border-radius: 25px;
    padding: 3px 9px;
}
.format-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
    margin-top: 36px;
}
.format-grid article {
    padding: 12px;
    background: #fff;
    border-radius: 10px;
}
.format-grid .marketing-output {
    border-radius: 5px;
}
.format-grid h3 {
    font:
        700 15px Inter,
        sans-serif;
    letter-spacing: 0;
    margin: 15px 0 7px;
}
.format-grid p {
    font-size: 12px;
    color: var(--muted);
    margin: 0;
}
.companion-section {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 70px;
    align-items: center;
}
.public-text-link,
.pricing-details {
    display: inline-flex;
    gap: 10px;
    align-items: center;
    font-size: 14px;
    font-weight: 600;
    color: var(--navy);
}
.companion-visual {
    display: flex;
    align-items: center;
    gap: 22px;
    min-width: 0;
}
.companion-visual > img {
    width: 34%;
    height: auto;
    border: 5px solid #122449;
    border-radius: 18px;
    box-shadow: 0 10px 25px #0f2b6a20;
}
.companion-visual > .marketing-output {
    width: 64%;
    border: 6px solid var(--navy);
    border-radius: 9px;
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
        700 42px/1.3 "Plus Jakarta Sans",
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
    .feature-inner {
        gap: 35px;
    }
    .desktop-navigation {
        gap: 20px;
    }
    .companion-section {
        gap: 35px;
    }
    .feature-inner {
        min-height: 370px;
        padding-block: 65px;
    }
    .document-page > p {
        font-size: 12px;
    }
    .companion-visual {
        gap: 12px;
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
        min-height: 38px;
        font-size: 12px;
    }
    .public-hero {
        padding: 45px 0;
    }
    .public-site h1 {
        font-size: 40px;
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
    .feature-inner,
    .companion-section {
        grid-template-columns: 1fr;
        gap: 30px;
    }
    .feature-reversed .feature-copy,
    .feature-reversed .feature-visual {
        order: unset;
    }
    .feature-inner {
        padding-block: 55px;
    }
    .feature-copy h2 {
        max-width: 520px;
    }
    .format-grid {
        grid-template-columns: 1fr 1fr;
        gap: 14px;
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
    .companion-visual {
        max-width: 540px;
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
        font-size: 35px;
    }
    .hero-pill {
        font-size: 9px;
    }
    .format-grid {
        gap: 10px;
    }
    .format-grid article {
        padding: 9px;
    }
    .excerpt-formats {
        gap: 10px;
    }
    .public-button {
        padding: 13px 18px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .public-site * {
        animation: none !important;
        transition: none !important;
        scroll-behavior: auto !important;
    }
}
</style>
