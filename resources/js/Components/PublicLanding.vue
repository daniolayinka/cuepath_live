<script setup>
import CuePathGlyph from "./CuePathGlyph.vue";
import StudioPlanBenefits from "./StudioPlanBenefits.vue";
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from "vue";
import { Head } from "@inertiajs/vue3";
import {
    ArrowRight,
    ArrowUpRight,
    Check,
    ChevronDown,
    Menu,
    X,
    BookOpen,
    Quote,
    Monitor,
    Layers,
    Users,
    Smartphone,
    Mic,
    FileText,
} from "lucide-vue-next";
import PublicSeo from "./PublicSeo.vue";
import landingSections from "../../content/landing-sections.json";
const copyDefaults = Object.fromEntries(
    landingSections.flatMap((section) =>
        section.copy.map((field) => [field.key, field.default]),
    ),
);
const imageDefaults = Object.fromEntries(
    landingSections.flatMap((section) =>
        section.images.map((field) => [field.key, field]),
    ),
);
function copy(key) {
    return props.content?.landing_copy?.[key] ?? copyDefaults[key];
}
function imageUrl(key) {
    return (
        props.content?.landing_images?.[key]?.url || imageDefaults[key].default
    );
}
function imageAlt(key) {
    return props.content?.landing_images?.[key]?.alt ?? imageDefaults[key].alt;
}

const props = defineProps({
    appUrl: String,
    content: Object,
    seo: Object,
    studioTrialOffer: Object,
    prices: Object,
    defaultPaidPlan: Object,
    faqs: { type: Array, default: () => [] },
    preview: Boolean,
});
const menuOpen = ref(false);
const heroMotionPaused = ref(false);
const heroColumns = [
    ["hero_image_1", "hero_image_2", "hero_image_3"],
    ["hero_image_3", "hero_image_1", "hero_image_2"],
];
const activeDemo = ref(0);
const displayedDemo = ref(0);
const demoImageReady = ref([]);
const demoImageErrors = ref([]);
const annual = ref(false);
const demo = ref(null);
const demoTrack = ref(null);
const demoStage = ref(null);
const header = ref(null);
const scrollDemoEnabled = ref(false);
const demoHeaderHeight = ref(80);
const demoStageHeight = ref(728);
const demoTrackHeight = ref(728);
let motionPreference;
let demoScrollFrame = 0;
let demoIntersection;
let demoInView = true;
let demoDisposed = false;
const demoScrollStyle = computed(() =>
    scrollDemoEnabled.value
        ? {
              "--demo-header-height": `${demoHeaderHeight.value}px`,
              "--demo-stage-height": `${demoStageHeight.value}px`,
              height: `${demoTrackHeight.value}px`,
          }
        : undefined,
);
const screens = computed(() =>
    landingSections
        .find((section) => section.key === "demo")
        .images.map((field, index) => ({
            label: copy(`demo_tab_${index + 1}`),
            caption: copy(`demo_caption_${index + 1}`),
            image: imageUrl(field.key),
            alt: imageAlt(field.key),
        })),
);
// Keep decoded layers mounted. Only the incoming/outgoing opacity changes;
// neither image URLs nor the panel's geometry change as the user scrolls.
watch(activeDemo, (index) => {
    if (demoImageReady.value[index]) displayedDemo.value = index;
});
async function prepareDemoImage(index, event) {
    const image = event.currentTarget;
    try {
        await image.decode();
    } catch {
        // A loaded image can still be usable when decode() is unavailable/fails.
    }
    if (demoDisposed || !image.naturalWidth) return;
    demoImageReady.value[index] = true;
    demoImageErrors.value[index] = false;
    if (activeDemo.value === index) displayedDemo.value = index;
}
function updateDemoFromScroll() {
    if (!scrollDemoEnabled.value || !demoTrack.value) return;
    const bounds = demoTrack.value.getBoundingClientRect();
    const step =
        (demoTrackHeight.value - demoStageHeight.value) / screens.value.length;
    if (step <= 0) return;
    const position = (demoHeaderHeight.value - bounds.top) / step;
    const index = Math.max(
        0,
        Math.min(screens.value.length - 1, Math.floor(position)),
    );
    // A small boundary tolerance prevents trackpad jitter repeatedly reversing a fade.
    if (index > activeDemo.value && position < activeDemo.value + 1.035) return;
    if (index < activeDemo.value && position > activeDemo.value - 0.035) return;
    if (index !== activeDemo.value) activeDemo.value = index;
}
function queueDemoScroll() {
    if (!scrollDemoEnabled.value || !demoInView || demoScrollFrame) return;
    demoScrollFrame = requestAnimationFrame(() => {
        demoScrollFrame = 0;
        updateDemoFromScroll();
    });
}
function measureDemo() {
    scrollDemoEnabled.value =
        !motionPreference?.matches && window.innerHeight >= 600;
    demoHeaderHeight.value = header.value?.offsetHeight || 80;
    demoStageHeight.value = window.innerHeight - demoHeaderHeight.value;
    const step = Math.max(280, Math.min(520, window.innerHeight * 0.65));
    demoTrackHeight.value = demoStageHeight.value + step * screens.value.length;
    nextTick(updateDemoFromScroll);
}
function selectDemo(index) {
    activeDemo.value = (index + screens.value.length) % screens.value.length;
    if (!scrollDemoEnabled.value || !demoTrack.value || !demoStage.value)
        return;
    const bounds = demoTrack.value.getBoundingClientRect();
    const step =
        (demoTrackHeight.value - demoStageHeight.value) / screens.value.length;
    // Move the page to the selected chapter so the next scroll continues from it.
    window.scrollTo({
        top:
            window.scrollY +
            bounds.top -
            demoHeaderHeight.value +
            step * (activeDemo.value + 0.15),
        behavior: "instant",
    });
}
function changeDemo(index, event) {
    selectDemo(index);
    event.currentTarget.parentElement
        .querySelectorAll('[role="tab"]')
        [activeDemo.value].focus({ preventScroll: true });
}
onMounted(() => {
    motionPreference = matchMedia("(prefers-reduced-motion: reduce)");
    motionPreference.addEventListener("change", measureDemo);
    window.addEventListener("scroll", queueDemoScroll, { passive: true });
    window.addEventListener("resize", measureDemo, { passive: true });
    measureDemo();
    if (demoTrack.value && "IntersectionObserver" in window) {
        demoIntersection = new IntersectionObserver(([entry]) => {
            demoInView = entry.isIntersecting;
            if (demoInView) queueDemoScroll();
        });
        demoIntersection.observe(demoTrack.value);
    }
});
onBeforeUnmount(() => {
    demoDisposed = true;
    demoIntersection?.disconnect();
    motionPreference?.removeEventListener("change", measureDemo);
    window.removeEventListener("scroll", queueDemoScroll);
    window.removeEventListener("resize", measureDemo);
    if (demoScrollFrame) cancelAnimationFrame(demoScrollFrame);
});
function openDemo() {
    demo.value?.scrollIntoView({
        behavior: matchMedia("(prefers-reduced-motion: reduce)").matches
            ? "instant"
            : "smooth",
        block: "start",
    });
    demo.value?.focus({ preventScroll: true });
}
const title = computed(
    () =>
        props.content?.hero_title ??
        "Your live production studio, right in your browser.",
);
const description = computed(
    () =>
        props.content?.hero_description ??
        "Switch the camera. Mix the sound. Cue what’s next.",
);
const money = (value) =>
    new Intl.NumberFormat("en-NG", {
        style: "currency",
        currency: "NGN",
        maximumFractionDigits: 0,
    }).format(value / 100);
const monthlyAmount = computed(() => props.prices?.monthly ?? 500000);
const annualAmount = computed(() => props.prices?.annual ?? 5000000);
const saving = computed(() =>
    Math.max(0, monthlyAmount.value * 12 - annualAmount.value),
);
const price = computed(() =>
    money(annual.value ? annualAmount.value : monthlyAmount.value),
);
const highlights = computed(() => [
    {
        icon: BookOpen,
        title: copy("feature_1_title"),
        text: copy("feature_1_text"),
    },
    {
        icon: Quote,
        title: copy("feature_2_title"),
        text: copy("feature_2_text"),
    },
    {
        icon: FileText,
        title: copy("feature_3_title"),
        text: copy("feature_3_text"),
    },
    {
        icon: Layers,
        title: copy("feature_4_title"),
        text: copy("feature_4_text"),
    },
    {
        icon: Mic,
        title: copy("feature_5_title"),
        text: copy("feature_5_text"),
    },
    {
        icon: Users,
        title: copy("feature_6_title"),
        text: copy("feature_6_text"),
    },
]);
</script>

<template>
    <div class="landing">
        <PublicSeo :seo="seo" />
        <Head
            ><link rel="stylesheet" href="/marketing/fonts.css" /><link
                rel="preload"
                href="/fonts/cuepath-display-bold.woff2"
                as="font"
                type="font/woff2"
                crossorigin="anonymous"
        /></Head>
        <div v-if="preview" class="preview-notice" role="status">
            Private preview · saved draft
        </div>
        <a class="skip-link" href="#main-content">Skip to content</a>
        <header ref="header" class="site-header">
            <div class="wide header-inner">
                <a class="brand brand-light" href="/" aria-label="CuePath home"
                    ><img
                        :src="'/brand/cuepath-white.svg'"
                        width="44"
                        height="38"
                        alt=""
                    /><span>CuePath</span></a
                >
                <nav class="desktop-nav" aria-label="Main navigation">
                    <a href="#features">Product</a
                    ><a href="#use-cases">Use cases</a
                    ><a href="#pricing">Pricing</a><a href="/blog">Blog</a
                    ><a href="#faq">FAQ</a>
                </nav>
                <div class="header-actions">
                    <a class="sign-in" href="/start/login">Sign in</a
                    ><a class="button button-small" href="/start/register"
                        >Start free</a
                    ><button
                        class="menu-toggle"
                        :aria-expanded="menuOpen"
                        aria-controls="landing-menu"
                        :aria-label="
                            menuOpen ? 'Close navigation' : 'Open navigation'
                        "
                        @click="menuOpen = !menuOpen"
                    >
                        <component :is="menuOpen ? X : Menu" :size="24" />
                    </button>
                </div>
            </div>
            <nav
                v-if="menuOpen"
                id="landing-menu"
                class="mobile-nav"
                aria-label="Mobile navigation"
            >
                <a
                    v-for="[label, href] in [
                        ['Product', '#features'],
                        ['Use cases', '#use-cases'],
                        ['Pricing', '#pricing'],
                        ['Blog', '/blog'],
                        ['FAQ', '#faq'],
                    ]"
                    :key="href"
                    :href="href"
                    @click="menuOpen = false"
                    >{{ label }}<ArrowUpRight :size="17"
                /></a>
            </nav>
        </header>
        <main id="main-content">
            <section class="hero" aria-labelledby="hero-title">
                <div class="wide hero-inner">
                    <div class="hero-copy">
                        <h1 id="hero-title">{{ title }}</h1>
                        <p class="hero-description">{{ description }}</p>
                        <a class="button hero-button" href="/start/register"
                            >{{ copy("hero_2") }}<ArrowRight :size="18"
                        /></a>
                    </div>
                    <div
                        class="output-gallery"
                        :class="{ 'is-paused': heroMotionPaused }"
                        role="group"
                        aria-label="Examples of CuePath audience graphics"
                    >
                        <div class="gallery-columns">
                            <div
                                v-for="(column, columnIndex) in heroColumns"
                                :key="columnIndex"
                                class="gallery-column"
                                :aria-hidden="
                                    columnIndex === 1 ? 'true' : undefined
                                "
                            >
                                <div class="gallery-track">
                                    <div
                                        v-for="repeat in 4"
                                        :key="repeat"
                                        class="gallery-set"
                                        :aria-hidden="
                                            repeat > 1 ? 'true' : undefined
                                        "
                                    >
                                        <img
                                            v-for="(key, imageIndex) in column"
                                            :key="key"
                                            :src="imageUrl(key)"
                                            :alt="
                                                columnIndex === 0 &&
                                                repeat === 1
                                                    ? imageAlt(key)
                                                    : ''
                                            "
                                            width="423"
                                            height="238"
                                            decoding="async"
                                            :fetchpriority="
                                                columnIndex === 0 &&
                                                repeat === 1 &&
                                                imageIndex === 0
                                                    ? 'high'
                                                    : 'auto'
                                            "
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="hero-motion-toggle"
                            :aria-pressed="heroMotionPaused"
                            @click="heroMotionPaused = !heroMotionPaused"
                        >
                            {{
                                heroMotionPaused
                                    ? "Play motion"
                                    : "Pause motion"
                            }}
                        </button>
                    </div>
                </div>
            </section>
            <section
                id="product-demo"
                ref="demo"
                class="demo-section section"
                :class="{ 'is-scroll-demo': scrollDemoEnabled }"
                tabindex="-1"
                aria-labelledby="demo-title"
            >
                <div class="wide">
                    <div class="center section-heading">
                        <h2 id="demo-title">{{ copy("demo_1") }}</h2>
                        <p>{{ copy("demo_2") }}</p>
                    </div>
                </div>
                <div
                    ref="demoTrack"
                    class="demo-scroll-track"
                    :style="demoScrollStyle"
                >
                    <div ref="demoStage" class="demo-sticky">
                        <div class="wide">
                            <div class="demo-surface">
                                <div
                                    id="demo-panel"
                                    class="demo-panel"
                                    role="tabpanel"
                                    :aria-labelledby="
                                        'demo-tab-' + displayedDemo
                                    "
                                    :aria-busy="
                                        !demoImageReady[activeDemo] &&
                                        !demoImageErrors[activeDemo]
                                    "
                                    tabindex="0"
                                >
                                    <img
                                        v-for="(screen, index) in screens"
                                        :key="screen.image"
                                        class="demo-image"
                                        :class="{
                                            'is-active':
                                                displayedDemo === index,
                                        }"
                                        :src="screen.image"
                                        :alt="
                                            displayedDemo === index
                                                ? screen.alt
                                                : ''
                                        "
                                        :aria-hidden="displayedDemo !== index"
                                        :loading="
                                            index === activeDemo
                                                ? 'eager'
                                                : 'lazy'
                                        "
                                        :fetchpriority="
                                            index === activeDemo
                                                ? 'auto'
                                                : 'low'
                                        "
                                        decoding="async"
                                        width="1460"
                                        height="808"
                                        @load="prepareDemoImage(index, $event)"
                                        @error="demoImageErrors[index] = true"
                                    />
                                    <span
                                        v-if="
                                            displayedDemo !== activeDemo &&
                                            !demoImageErrors[activeDemo]
                                        "
                                        class="demo-image-loading"
                                        role="status"
                                        >Loading screenshot…</span
                                    >
                                </div>
                            </div>
                            <div
                                class="demo-tabs"
                                role="tablist"
                                aria-label="Explore the CuePath studio"
                            >
                                <button
                                    v-for="(screen, index) in screens"
                                    :id="'demo-tab-' + index"
                                    :key="screen.label"
                                    role="tab"
                                    :aria-selected="activeDemo === index"
                                    aria-controls="demo-panel"
                                    :tabindex="activeDemo === index ? 0 : -1"
                                    @click="selectDemo(index)"
                                    @keydown.right.prevent="
                                        changeDemo(activeDemo + 1, $event)
                                    "
                                    @keydown.left.prevent="
                                        changeDemo(activeDemo - 1, $event)
                                    "
                                    @keydown.home.prevent="
                                        changeDemo(0, $event)
                                    "
                                    @keydown.end.prevent="
                                        changeDemo(screens.length - 1, $event)
                                    "
                                >
                                    {{ screen.label }}
                                </button>
                            </div>
                            <p class="demo-caption" aria-live="polite">
                                {{
                                    demoImageErrors[activeDemo]
                                        ? "This screenshot could not load. Please choose another tab."
                                        : screens[displayedDemo].caption
                                }}
                            </p>
                            <div
                                v-if="scrollDemoEnabled"
                                class="demo-scroll-guide"
                            >
                                <span
                                    >{{
                                        String(activeDemo + 1).padStart(2, "0")
                                    }}
                                    /
                                    {{
                                        String(screens.length).padStart(2, "0")
                                    }}</span
                                >
                                <span>{{ copy("demo_3") }}</span>
                                <a href="#use-cases"
                                    >{{ copy("demo_4") }}<ArrowRight :size="14"
                                /></a>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            <section
                id="use-cases"
                class="use-cases section"
                aria-labelledby="use-cases-title"
            >
                <div class="wide">
                    <p class="eyebrow ink-eyebrow">{{ copy("use_cases_1") }}</p>
                    <h2 id="use-cases-title">{{ copy("use_cases_2") }}</h2>
                    <div class="use-case-grid">
                        <article>
                            <div class="case-number">
                                {{ copy("use_cases_3") }}
                            </div>
                            <h3>{{ copy("use_cases_4") }}</h3>
                            <p>{{ copy("use_cases_5") }}</p>
                            <img
                                :src="imageUrl('use_cases_image_1')"
                                :alt="imageAlt('use_cases_image_1')"
                                width="423"
                                height="238"
                                loading="lazy"
                            /><a href="/features" class="text-link"
                                >{{ copy("use_cases_6")
                                }}<ArrowUpRight :size="18"
                            /></a>
                        </article>
                        <article>
                            <div class="case-number">
                                {{ copy("use_cases_7") }}
                            </div>
                            <h3>{{ copy("use_cases_8") }}</h3>
                            <p>{{ copy("use_cases_9") }}</p>
                            <img
                                :src="imageUrl('use_cases_image_2')"
                                :alt="imageAlt('use_cases_image_2')"
                                width="423"
                                height="238"
                                loading="lazy"
                            /><a href="/features" class="text-link"
                                >{{ copy("use_cases_10")
                                }}<ArrowUpRight :size="18"
                            /></a>
                        </article>
                    </div>
                </div>
            </section>
            <section id="how-it-works" class="workflow section">
                <div class="wide workflow-inner">
                    <div>
                        <p class="eyebrow">{{ copy("workflow_1") }}</p>
                        <h2>{{ copy("workflow_2") }}</h2>
                        <button class="text-link light-link" @click="openDemo">
                            {{ copy("workflow_3") }}<ArrowUpRight :size="18" />
                        </button>
                    </div>
                    <ol class="workflow-steps">
                        <li>
                            <span>{{ copy("workflow_4") }}</span>
                            <div>
                                <h3>{{ copy("workflow_5") }}</h3>
                                <p>{{ copy("workflow_6") }}</p>
                            </div>
                        </li>
                        <li>
                            <span>{{ copy("workflow_7") }}</span>
                            <div>
                                <h3>{{ copy("workflow_8") }}</h3>
                                <p>{{ copy("workflow_9") }}</p>
                            </div>
                        </li>
                        <li>
                            <span>{{ copy("workflow_10") }}</span>
                            <div>
                                <h3>{{ copy("workflow_11") }}</h3>
                                <p>{{ copy("workflow_12") }}</p>
                            </div>
                        </li>
                    </ol>
                </div>
            </section>
            <section id="features" class="section feature-section">
                <div class="wide">
                    <div class="heading-row">
                        <div>
                            <p class="eyebrow ink-eyebrow">
                                {{ copy("features_1") }}
                            </p>
                            <h2>{{ copy("features_2") }}</h2>
                        </div>
                        <a href="/features" class="text-link"
                            >{{ copy("features_3") }}<ArrowUpRight :size="18"
                        /></a>
                    </div>
                    <div class="feature-grid">
                        <article
                            v-for="feature in highlights"
                            :key="feature.title"
                        >
                            <component
                                :is="feature.icon"
                                :size="25"
                                :stroke-width="1.5"
                                aria-hidden="true"
                            />
                            <h3>{{ feature.title }}</h3>
                            <p>{{ feature.text }}</p>
                        </article>
                    </div>
                    <p class="feature-footnote">{{ copy("features_4") }}</p>
                </div>
            </section>
            <section class="outputs-section section">
                <div class="wide output-inner">
                    <div class="output-visual">
                        <img
                            :src="imageUrl('outputs_image_1')"
                            :alt="imageAlt('outputs_image_1')"
                            width="423"
                            height="238"
                            loading="lazy"
                        /><span class="visual-caption">{{
                            copy("outputs_1")
                        }}</span>
                    </div>
                    <div>
                        <p class="eyebrow ink-eyebrow">
                            {{ copy("outputs_2") }}
                        </p>
                        <h2>{{ copy("outputs_3") }}</h2>
                        <p>{{ copy("outputs_4") }}</p>
                        <ul class="quiet-list">
                            <li>
                                <Monitor :size="18" />{{ copy("outputs_5") }}
                            </li>
                            <li>
                                <Layers :size="18" />{{ copy("outputs_6") }}
                            </li>
                            <li>
                                <FileText :size="18" />{{ copy("outputs_7") }}
                            </li>
                        </ul>
                        <a href="/features" class="text-link"
                            >{{ copy("outputs_8") }}<ArrowUpRight :size="18"
                        /></a>
                    </div>
                </div>
            </section>
            <section class="companion-section section">
                <div class="wide companion-inner">
                    <div>
                        <p class="eyebrow">{{ copy("companion_1") }}</p>
                        <h2>{{ copy("companion_2") }}</h2>
                        <p>{{ copy("companion_3") }}</p>
                        <div class="companion-points">
                            <span
                                ><Smartphone :size="18" />{{
                                    copy("companion_4")
                                }}</span
                            ><span
                                ><Users :size="18" />{{
                                    copy("companion_5")
                                }}</span
                            >
                        </div>
                        <a
                            :href="(appUrl || '') + '/companion'"
                            class="text-link light-link"
                            >{{ copy("companion_6")
                            }}<ArrowUpRight :size="18" /></a
                        ><small>{{ copy("companion_7") }}</small>
                    </div>
                    <figure class="phone-capture">
                        <img
                            :src="imageUrl('companion_image_1')"
                            :alt="imageAlt('companion_image_1')"
                            width="390"
                            height="844"
                            loading="lazy"
                        />
                        <figcaption>{{ copy("companion_8") }}</figcaption>
                    </figure>
                </div>
            </section>
            <section id="pricing" class="section pricing-section">
                <div class="wide">
                    <div class="center section-heading">
                        <p class="eyebrow ink-eyebrow">
                            {{ copy("pricing_1") }}
                        </p>
                        <h2>{{ copy("pricing_2") }}</h2>
                        <p>{{ copy("pricing_3") }}</p>
                    </div>
                    <div
                        class="billing-toggle"
                        role="group"
                        aria-label="Billing period"
                    >
                        <button :aria-pressed="!annual" @click="annual = false">
                            {{ copy("pricing_4") }}</button><button
                            :aria-pressed="annual"
                            @click="annual = true"
                        >
                            {{ copy("pricing_5")
                            }}<span v-if="saving > 0"
                                >Save {{ money(saving) }}</span
                            >
                        </button>
                    </div>
                    <div class="plan-grid">
                        <article class="plan">
                            <span class="plan-label">{{
                                copy("pricing_6")
                            }}</span>
                            <h3>{{ copy("pricing_7") }}</h3>
                            <p class="plan-price">
                                {{ copy("pricing_8") }}
                            </p>
                            <p>{{ copy("pricing_9") }}</p>
                            <ul>
                                <li>
                                    <Check :size="16" />{{ copy("pricing_10") }}
                                </li>
                                <li>
                                    <Check :size="16" />{{ copy("pricing_11") }}
                                </li>
                                <li>
                                    <Check :size="16" />{{ copy("pricing_12") }}
                                </li>
                            </ul>
                            <a href="/start/login" class="button button-outline"
                                >{{ copy("pricing_13") }}<ArrowRight :size="17"
                            /></a>
                        </article>
                        <article class="plan paid-plan">
                            <span class="plan-label">{{
                                copy("pricing_14")
                            }}</span>
                            <h3>
                                {{ defaultPaidPlan?.name || "CuePath Studio" }}
                            </h3>
                            <p class="plan-price" aria-live="polite">
                                {{ price
                                }}<small>
                                    / {{ annual ? "year" : "month" }}</small
                                >
                            </p>
                            <p v-if="defaultPaidPlan?.slug === 'paid'">
                                {{ copy("pricing_15") }}
                            </p>
                            <StudioPlanBenefits
                                summary
                                :plan="defaultPaidPlan"
                                :overrides="content?.landing_copy"
                            />
                            <a :href="studioTrialOffer ? '/start/register' : '/start/billing'" class="button"
                                >{{ studioTrialOffer?.label ?? copy("pricing_16")
                                }}<ArrowRight :size="17" /></a
                            ><small class="renewal-note">{{
                                studioTrialOffer?.note ?? copy("pricing_17")
                            }}</small>
                            <section
                                v-if="
                                    defaultPaidPlan?.features?.includes(
                                        'video',
                                    ) && defaultPaidPlan.studio_live
                                "
                                class="live-offer"
                            >
                                <h4><CuePathGlyph name="live_input" brand variant="solid" :size="20" /> Studio Live</h4>
                                <p>
                                    Optional add-on ·
                                    {{
                                        money(
                                            defaultPaidPlan.studio_live[
                                                annual
                                                    ? "annual_amount"
                                                    : "monthly_amount"
                                            ],
                                        )
                                    }}
                                    <span
                                        v-if="defaultPaidPlan.studio_live.beta"
                                        >· Beta Features</span
                                    >
                                </p>
                                <p>{{ copy("live_intro") }}</p>
                                <a
                                    href="/start/billing"
                                    class="button button-outline"
                                    >{{ copy("live_cta") }}</a
                                >
                            </section>
                        </article>
                    </div>
                    <p class="shared-output">
                        {{ copy("pricing_shared_output") }}
                    </p>
                    <a class="text-link pricing-link" href="/pricing"
                        >{{ copy("pricing_18") }}<ArrowUpRight :size="18"
                    /></a>
                </div>
            </section>
            <section v-if="faqs.length" id="faq" class="section faq-section">
                <div class="wide faq-inner">
                    <div>
                        <p class="eyebrow ink-eyebrow">{{ copy("faq_1") }}</p>
                        <h2>{{ copy("faq_2") }}</h2>
                        <p>{{ copy("faq_3") }}</p>
                    </div>
                    <div class="faq-list">
                        <details v-for="faq in faqs.slice(0, 6)" :key="faq.id">
                            <summary>
                                {{ faq.title
                                }}<ChevronDown :size="19" aria-hidden="true" />
                            </summary>
                            <p>{{ faq.answer }}</p>
                        </details>
                    </div>
                </div>
            </section>
            <section class="closing section">
                <div class="wide">
                    <p class="eyebrow">{{ copy("closing_1") }}</p>
                    <h2>{{ copy("closing_2") }}</h2>
                    <p>{{ copy("closing_3") }}</p>
                    <a href="/start/register" class="button"
                        >{{ copy("closing_4") }}<ArrowRight :size="18" /></a
                    ><a class="closing-signin" href="/start/login"
                        >{{ copy("closing_5") }}<ArrowUpRight :size="15"
                    /></a>
                </div>
            </section>
        </main>
        <footer class="site-footer">
            <div class="wide footer-grid">
                <div class="footer-brand">
                    <a class="brand" href="/" aria-label="CuePath home"
                        ><img
                            :src="'/brand/cuepath-color.svg'"
                            width="40"
                            height="34"
                            alt=""
                        /><span>CuePath</span></a
                    >
                    <p class="footer-description">
                        {{ copy("footer_tagline") }}
                    </p>
                </div>
                <nav aria-label="Product links">
                    <strong>Product</strong><a href="/features">Features</a
                    ><a href="#use-cases">Use cases</a
                    ><a href="#how-it-works">How it works</a
                    ><a href="/pricing">Pricing</a>
                </nav>
                <nav aria-label="Help and resources">
                    <strong>Resources</strong><a href="/blog">Blog</a
                    ><a href="/privacy-policy">Privacy policy</a
                    > <a href="/terms-of-service">Terms of service</a><a href="#faq">Frequently asked questions</a
                    ><a href="/start/login">Sign in</a
                    ><a :href="(appUrl || '') + '/forgot-password'"
                        >Account recovery</a
                    >
                </nav>
                <div class="footer-bottom">
                    <span
                        >© {{ new Date().getFullYear() }} CuePath. All rights
                        reserved.</span
                    ><span>{{ copy("footer_note") }}</span>
                </div>
            </div>
        </footer>
    </div>
</template>

<style scoped>
.landing {
    font:
        400 var(--cuepath-type-body)/1.65 Inter,
        Arial,
        sans-serif;
    color: var(--cuepath-ink);
    background: var(--cuepath-white);
    min-width: 0;
}
.landing * {
    box-sizing: border-box;
}
.landing a {
    color: inherit;
    text-decoration: none;
}
.landing button {
    font: inherit;
    cursor: pointer;
}
.landing :is(a, button, summary, [tabindex]):focus-visible {
    outline: 3px solid var(--cuepath-focus);
    outline-offset: 5px;
}
.footer-description {
    white-space: pre-line;
}
.landing h1,
.landing h2 {
    white-space: pre-line;
    font-family: var(--cuepath-font-display);
    font-weight: var(--cuepath-weight-hero);
    letter-spacing: -0.025em;
}
.landing h1 {
    font-size: var(--cuepath-type-display);
    line-height: 1.12;
    white-space: pre-line;
    margin: 0 0 30px;
}
.landing h2 {
    font-weight: var(--cuepath-weight-heading);
    letter-spacing: normal;
    font-size: var(--cuepath-type-section);
    line-height: 1.16;
    margin: 0 0 24px;
}
.landing h3 {
    font-family: "Plus Jakarta Sans", Inter, sans-serif;
    letter-spacing: -0.025em;
    font-size: var(--cuepath-type-card-title);
    line-height: 1.35;
    margin: 0 0 14px;
}
.landing p {
    margin: 0 0 24px;
}
.landing img {
    max-width: 100%;
    height: auto;
}
.wide {
    width: min(100% - 96px, 1312px);
    margin-inline: auto;
}
.section {
    padding-block: 100px;
    scroll-margin-top: 90px;
}
.eyebrow {
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: var(--cuepath-on-brand-muted);
    margin-bottom: 28px !important;
}
.ink-eyebrow {
    color: var(--cuepath-ink);
}
.center {
    text-align: center;
}
.section-heading {
    margin: 0 auto 54px;
}
.section-heading > p:not(.eyebrow) {
    font-size: var(--cuepath-type-lead);
    color: var(--cuepath-ink-muted);
}
.button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: var(--cuepath-button-gap);
    border: 1px solid transparent;
    border-radius: var(--cuepath-button-radius);
    padding: var(--cuepath-button-padding);
    min-height: var(--cuepath-button-height);
    background: var(--cuepath-lime);
    color: var(--cuepath-ink) !important;
    font-size: var(--cuepath-button-font-size);
    font-weight: var(--cuepath-button-font-weight-primary);
    line-height: 1.25;
    transition:
        background 0.15s,
        transform 0.15s;
}
.button:hover {
    background: var(--cuepath-action-hover);
    transform: translateY(-2px);
}
.button-small {
    min-height: var(--cuepath-button-height-sm);
    padding: var(--cuepath-button-padding-sm);
}
.header-actions .button-small {
    min-height: var(--cuepath-button-height);
    padding: var(--cuepath-button-padding);
}
.button-outline {
    background: transparent;
    border-color: var(--cuepath-border);
    color: var(--cuepath-navy) !important;
}
.button-outline:hover {
    background: var(--cuepath-surface-soft);
}
.text-link {
    display: inline-flex;
    align-items: center;
    gap: 15px;
    font-size: 14px;
    font-weight: 600;
    border: 0;
    border-bottom: 1px solid var(--cuepath-lime);
    padding: 0 0 6px;
    background: none;
    line-height: 1.5;
}
.text-link:hover {
    color: var(--cuepath-ink);
}
.light-link {
    color: var(--cuepath-white);
    border-color: var(--cuepath-lime);
}
.light-link:hover {
    color: var(--cuepath-lime);
}
.brand {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    font:
        700 var(--cuepath-type-brand)/1 "CuePath Display",
        sans-serif;
    white-space: nowrap;
}
.brand img {
    width: 43px;
    height: 37px;
    object-fit: contain;
}
.brand-light {
    color: var(--cuepath-white) !important;
}
.site-header {
    background: var(--cuepath-navy);
    color: var(--cuepath-on-brand-muted);
    position: sticky;
    top: 0;
    z-index: 30;
    border-bottom: 1px solid var(--cuepath-border-on-brand);
}
.header-inner {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
    align-items: center;
    gap: 42px;
    height: 80px;
}
.desktop-nav {
    display: flex;
    gap: 30px;
    align-items: center;
    font-size: 13px;
}
.desktop-nav a:hover,
.sign-in:hover {
    color: var(--cuepath-lime);
}
.header-actions {
    display: flex;
    align-items: center;
    gap: 26px;
    margin-left: auto;
    font-size: 13px;
}
.menu-toggle {
    display: none;
    background: none;
    border: 0;
    color: var(--cuepath-white);
    padding: 8px;
}
.mobile-nav {
    padding: 12px 24px 22px;
    border-top: 1px solid var(--cuepath-border-on-brand);
}
.mobile-nav a {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 12px 0;
}
.skip-link {
    position: fixed;
    top: -100px;
    left: 20px;
    background: white;
    padding: 12px;
    z-index: 50;
}
.skip-link:focus {
    top: 10px;
}
.preview-notice {
    background: var(--cuepath-success-surface);
    padding: 12px;
    text-align: center;
    font-size: 13px;
}
.hero {
    /* Hero-only scale: one pixel below the shared display scale at every width. */
    --hero-title-size: calc(var(--cuepath-type-display) - 1px);
    background: var(--cuepath-navy);
    color: var(--cuepath-white);
    overflow: hidden;
}
.hero-inner {
    position: relative;
    min-height: clamp(600px, calc(100svh - 80px), 720px);
    display: flex;
    align-items: center;
}
.hero-copy {
    width: 51%;
    padding: 48px 0;
    position: relative;
    z-index: 2;
}
.hero h1 {
    font-size: var(--hero-title-size);
}
.hero-description {
    font-size: var(--cuepath-type-lead);
    line-height: 1.55;
    max-width: 520px;
    color: var(--cuepath-on-brand-muted);
    margin-bottom: 28px !important;
}
.hero-button {
    min-width: 180px;
    min-height: var(--cuepath-button-height-lg);
    padding: var(--cuepath-button-padding-lg);
    font-size: var(--cuepath-button-font-size-lg);
}
.output-gallery {
    position: absolute;
    left: 54%;
    top: 0;
    width: 50%;
    height: 100%;
    overflow: hidden;
}
.gallery-columns {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    height: 100%;
    mask-image: linear-gradient(
        to bottom,
        transparent,
        black 12%,
        black 88%,
        transparent
    );
}
.gallery-column {
    min-width: 0;
}
.gallery-track {
    display: flex;
    flex-direction: column;
    animation: hero-output-scroll 48s linear infinite;
}
.gallery-column:first-child .gallery-track {
    animation-direction: reverse;
}
.gallery-column:nth-child(2) .gallery-track {
    animation-duration: 58s;
}
.gallery-set {
    display: flex;
    flex-direction: column;
    gap: 16px;
    padding-bottom: 16px;
    flex: none;
}
.output-gallery img {
    display: block;
    width: 100%;
    height: auto;
    aspect-ratio: 423 / 238;
    object-fit: contain;
    background: var(--cuepath-navy);
    box-shadow: 0 12px 30px var(--cuepath-shadow);
}
.output-gallery.is-paused .gallery-track {
    animation-play-state: paused;
}
.landing .hero-motion-toggle {
    position: absolute;
    top: 18px;
    right: 12px;
    z-index: 2;
    border: 1px solid var(--cuepath-border-on-brand);
    background: var(--cuepath-navy);
    color: var(--cuepath-white);
    padding: 4px 7px;
    border-radius: var(--cuepath-button-radius);
    min-height: 24px;
    font:
        8.444px/1.3 Inter,
        sans-serif;
    cursor: pointer;
}
.hero-motion-toggle:focus-visible {
    outline: 3px solid var(--cuepath-lime);
    outline-offset: 3px;
}
@keyframes hero-output-scroll {
    to {
        transform: translateY(-25%);
    }
}
.demo-section {
    padding-top: 70px;
    padding-bottom: 85px;
    background: var(--cuepath-surface-demo);
}
.demo-section
    :is(
        .section-heading > p,
        .demo-tabs button,
        .demo-caption,
        .demo-scroll-guide,
        .demo-scroll-guide > span:first-child
    ) {
    color: var(--cuepath-ink);
}
.demo-section .demo-tabs button[aria-selected="true"] {
    color: var(--cuepath-ink);
    border-color: var(--cuepath-navy);
}
.demo-section .section-heading {
    margin-bottom: 34px;
}
.demo-section h2 {
    font-size: var(--cuepath-type-display);
}
.demo-section .section-heading > p {
    font-size: var(--cuepath-type-lead);
}
.demo-surface {
    max-width: 1280px;
    margin: auto;
}
.demo-panel {
    position: relative;
    aspect-ratio: 1460/808;
    isolation: isolate;
    border: 1px solid var(--cuepath-border);
    border-radius: 15px;
    overflow: hidden;
    box-shadow: 0 18px 50px var(--cuepath-shadow-soft);
    background: var(--cuepath-navy);
}
.demo-panel .demo-image {
    position: absolute;
    inset: 0;
    display: block;
    width: 100%;
    height: 100%;
    object-fit: contain;
    opacity: 0;
    pointer-events: none;
    transition: opacity 320ms ease-in-out;
}
.demo-panel .demo-image.is-active {
    opacity: 1;
}
.demo-image-loading {
    position: absolute;
    z-index: 1;
    top: 12px;
    right: 12px;
    padding: 6px 10px;
    border-radius: 6px;
    background: var(--cuepath-surface-demo);
    color: var(--cuepath-ink);
    font-size: 11px;
}
.demo-tabs {
    display: flex;
    justify-content: center;
    gap: 34px;
    margin: 30px auto 0;
}
.demo-tabs button {
    padding: 10px 8px 14px;
    background: none;
    border: 0;
    border-bottom: 3px solid transparent;
    color: var(--cuepath-ink-muted);
    font-size: 16px;
    min-height: 44px;
}
.demo-tabs button[aria-selected="true"] {
    border-color: var(--cuepath-lime);
    color: var(--cuepath-navy);
    font-weight: 650;
}
.demo-caption {
    min-height: 3.3em;
    line-height: 1.65;
    text-align: center;
    color: var(--cuepath-ink-muted);
    font-size: 12px;
    margin: 18px 0 0 !important;
}
.use-cases {
    background: var(--cuepath-white);
}
.use-case-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    margin-top: 50px;
    gap: 70px;
}
.use-case-grid article + article {
    border-left: 1px solid var(--cuepath-border);
    padding-left: 70px;
}
.case-number {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.11em;
    color: var(--cuepath-ink-muted);
    margin-bottom: 24px;
}
.use-case-grid h3 {
    font-size: var(--cuepath-type-card-title);
}
.use-case-grid p {
    font-size: 15px;
    color: var(--cuepath-ink-muted);
    max-width: 490px;
    min-height: 74px;
}
.use-case-grid img {
    width: 100%;
    display: block;
    aspect-ratio: 16/9;
    object-fit: cover;
    margin: 26px 0;
}
.workflow {
    background: var(--cuepath-navy);
    color: var(--cuepath-white);
}
.workflow-inner {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 100px;
    align-items: center;
}
.workflow h2 {
    font-size: var(--cuepath-type-section);
}
.workflow-steps {
    list-style: none;
    margin: 0;
    padding: 0;
}
.workflow-steps li {
    display: flex;
    gap: 28px;
    padding: 27px 0;
    border-bottom: 1px solid var(--cuepath-border-on-brand);
}
.workflow-steps li:first-child {
    padding-top: 0;
}
.workflow-steps li:last-child {
    border: 0;
    padding-bottom: 0;
}
.workflow-steps > li > span {
    font:
        700 22px/1.4 "CuePath Display",
        sans-serif;
    color: var(--cuepath-lime);
}
.workflow-steps h3 {
    font-family: var(--cuepath-font-display);
    font-weight: var(--cuepath-weight-secondary);
    letter-spacing: normal;
    color: var(--cuepath-white);
    font-size: var(--cuepath-type-card-title);
    margin-bottom: 10px;
}
.workflow-steps p {
    font-size: 14px;
    color: var(--cuepath-on-brand-muted);
    margin: 0;
}
.heading-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 30px;
    margin-bottom: 30px;
}
.heading-row h2 {
    margin-bottom: 0;
}
.heading-row .text-link {
    margin-bottom: 7px;
}
.feature-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 0 52px;
    margin-top: 48px;
}
.feature-grid article {
    padding: 30px 0 20px;
    border-top: 1px solid var(--cuepath-border);
}
.feature-grid svg {
    color: var(--cuepath-ink);
    margin-bottom: 24px;
}
.feature-grid h3 {
    font-size: var(--cuepath-type-card-title);
}
.feature-grid p {
    font-size: 14px;
    color: var(--cuepath-ink-muted);
    max-width: 340px;
}
.feature-footnote {
    margin: 12px 0 0 !important;
    color: var(--cuepath-ink-muted);
    font-size: 12px;
}
.outputs-section {
    background: var(--cuepath-surface-soft);
}
.output-inner {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 80px;
    align-items: center;
}
.output-visual img {
    display: block;
    width: 100%;
    border: 1px solid var(--cuepath-border);
    box-shadow: 0 15px 40px var(--cuepath-shadow-soft);
}
.visual-caption {
    display: block;
    font-size: 11px;
    letter-spacing: 0.03em;
    text-align: center;
    margin-top: 18px;
    color: var(--cuepath-ink-muted);
}
.output-inner > div > p:not(.eyebrow) {
    font-size: 15px;
    color: var(--cuepath-ink-muted);
}
.quiet-list {
    list-style: none;
    padding: 0;
    margin: 26px 0 32px;
}
.quiet-list li {
    display: flex;
    align-items: flex-start;
    gap: 13px;
    font-size: 13px;
    margin: 13px 0;
}
.quiet-list svg {
    flex: none;
    color: var(--cuepath-ink);
}
.companion-section {
    background: var(--cuepath-navy);
    color: var(--cuepath-white);
}
.companion-inner {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 100px;
    align-items: center;
    max-width: 1110px;
}
.companion-section h2 {
    font-size: var(--cuepath-type-section);
}
.companion-inner > div > p:not(.eyebrow) {
    color: var(--cuepath-on-brand-muted);
    font-size: 15px;
    max-width: 470px;
}
.companion-points {
    display: flex;
    flex-direction: column;
    gap: 16px;
    margin: 30px 0;
}
.companion-points span {
    display: flex;
    align-items: center;
    gap: 12px;
    color: var(--cuepath-on-brand-muted);
    font-size: 13px;
}
.companion-points svg {
    color: var(--cuepath-lime);
    flex: none;
}
.companion-inner small {
    display: block;
    color: var(--cuepath-on-brand-muted);
    font-size: 11px;
    margin-top: 15px;
}
.phone-capture {
    margin: 0 auto;
    width: 280px;
    max-width: 100%;
}
.phone-capture img {
    display: block;
    width: 100%;
    border: 1px solid var(--cuepath-border);
    border-radius: 15px;
    box-shadow: 0 20px 55px var(--cuepath-shadow);
}
.phone-capture figcaption {
    font-size: 10px;
    color: var(--cuepath-on-brand-muted);
    margin-top: 16px;
    text-align: center;
}
.pricing-section {
    background: var(--cuepath-white);
}
.billing-toggle {
    display: flex;
    gap: 4px;
    padding: 5px;
    border: 1px solid var(--cuepath-border);
    border-radius: 30px;
    width: fit-content;
    margin: 0 auto 38px;
}
.billing-toggle button {
    border: 0;
    background: none;
    border-radius: 24px;
    padding: 10px 18px;
    font-size: 13px;
    color: var(--cuepath-ink-muted);
}
.billing-toggle button[aria-pressed="true"] {
    background: var(--cuepath-navy);
    color: var(--cuepath-white);
}
.billing-toggle span {
    font-size: 10px;
    padding-left: 7px;
}
.plan-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 28px;
    max-width: 960px;
    margin: auto;
}
.plan {
    border: 1px solid var(--cuepath-border);
    padding: 38px;
    border-radius: 14px;
    display: flex;
    flex-direction: column;
}
.plan-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--cuepath-ink-muted);
    margin-bottom: 20px;
}
.plan h3 {
    font-family: "CuePath Display", sans-serif;
    font-size: var(--cuepath-type-card-title);
    margin-bottom: 20px;
}
.plan-price {
    font:
        700 var(--cuepath-type-price)/1.3 "Plus Jakarta Sans",
        sans-serif;
    letter-spacing: -0.04em;
}
.plan-price small {
    font:
        400 12px/1.5 Inter,
        sans-serif;
    color: var(--cuepath-ink-muted);
    letter-spacing: 0;
    white-space: nowrap;
}
.plan > p:not(.plan-price) {
    font-size: var(--cuepath-type-body);
    color: var(--cuepath-ink-muted);
}
.plan ul {
    list-style: none;
    padding: 0;
    margin: 12px 0 32px;
    flex: 1;
}
.plan li {
    display: flex;
    gap: 12px;
    align-items: flex-start;
    font-size: 13px;
    margin: 12px 0;
}
.plan li svg {
    flex: none;
    color: var(--cuepath-ink);
    margin-top: 3px;
}
.live-offer {
    margin-top: 1.5rem;
    border-top: 1px solid currentColor;
    padding-top: 1rem;
}
.paid-plan {
    border-color: var(--cuepath-success-border);
    background: var(--cuepath-success-surface);
}
.renewal-note {
    display: block;
    text-align: center;
    font-size: 10px;
    color: var(--cuepath-ink-muted);
    margin-top: 12px;
}
.pricing-link {
    display: flex;
    width: fit-content;
    margin: 32px auto 0;
}
.faq-section {
    background: var(--cuepath-surface-soft);
    border-top: 1px solid var(--cuepath-border);
}
.faq-inner {
    display: grid;
    grid-template-columns: 4fr 6fr;
    gap: 100px;
}
.faq-inner > div > p:not(.eyebrow) {
    font-size: 14px;
    color: var(--cuepath-ink-muted);
    max-width: 290px;
}
.faq-list details {
    border-bottom: 1px solid var(--cuepath-border);
    padding: 24px 0;
}
.faq-list details:first-child {
    padding-top: 0;
}
.faq-list summary {
    font-size: 15px;
    font-weight: 600;
    list-style: none;
    cursor: pointer;
    display: flex;
    gap: 22px;
    justify-content: space-between;
    align-items: center;
    min-height: 26px;
}
.faq-list summary::-webkit-details-marker {
    display: none;
}
.faq-list summary svg {
    flex: none;
    color: var(--cuepath-ink-muted);
    transition: transform 0.15s;
}
.faq-list details[open] summary svg {
    transform: rotate(180deg);
}
.faq-list details p {
    font-size: 14px;
    color: var(--cuepath-ink-muted);
    line-height: 1.8;
    margin: 18px 30px 0 0;
    white-space: pre-wrap;
}
.closing {
    text-align: center;
    background: var(--cuepath-navy);
    color: var(--cuepath-white);
    padding-block: 105px;
}
.closing h2 {
    font-size: var(--cuepath-type-section);
}
.closing > div > p:not(.eyebrow) {
    color: var(--cuepath-on-brand-muted);
    font-size: 15px;
    margin-bottom: 32px;
}
.closing-signin {
    display: flex;
    width: fit-content;
    align-items: center;
    gap: 7px;
    margin: 22px auto 0;
    color: var(--cuepath-on-brand-muted) !important;
    font-size: 11px;
}
.site-footer {
    background: var(--cuepath-white);
    padding: 65px 0 25px;
}
.footer-grid {
    display: grid;
    grid-template-columns: 2fr 1fr 1fr;
    gap: 40px;
}
.footer-brand p {
    font-size: 12px;
    color: var(--cuepath-ink-muted);
    margin-top: 22px;
}
.footer-grid nav {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 12px;
    font-size: 12px;
    color: var(--cuepath-ink-muted);
}
.footer-grid nav strong {
    color: var(--cuepath-navy);
    margin-bottom: 5px;
}
.footer-grid nav a:hover {
    text-decoration: underline;
}
.footer-bottom {
    grid-column: 1/-1;
    display: flex;
    justify-content: space-between;
    gap: 20px;
    border-top: 1px solid var(--cuepath-border);
    padding-top: 25px;
    font-size: 10px;
    color: var(--cuepath-ink-muted);
}
.demo-section.is-scroll-demo {
    padding-bottom: 0;
}
.demo-scroll-track {
    position: relative;
}
.is-scroll-demo .demo-sticky {
    position: sticky;
    top: var(--demo-header-height);
    height: var(--demo-stage-height);
    padding: 18px 0;
    display: flex;
    align-items: center;
    background: var(--cuepath-surface-demo);
}
.is-scroll-demo .demo-surface {
    width: min(100%, calc((var(--demo-stage-height) - 180px) * 1460 / 808));
}
.is-scroll-demo .demo-tabs {
    margin-top: 16px;
    gap: 28px;
}
.is-scroll-demo .demo-tabs button {
    padding-bottom: 10px;
}
.is-scroll-demo .demo-caption {
    margin-top: 12px !important;
}
.demo-scroll-guide {
    max-width: 650px;
    margin: 18px auto 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    color: var(--cuepath-ink-muted);
    font-size: 11px;
}
.demo-scroll-guide > span:first-child {
    color: var(--cuepath-ink);
    font-variant-numeric: tabular-nums;
}
.demo-scroll-guide a {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 5px 0;
}
.demo-scroll-guide a:hover {
    color: var(--cuepath-navy);
}
@media (max-width: 560px) {
    .is-scroll-demo .demo-tabs {
        gap: 6px 12px;
    }
    .demo-scroll-guide {
        gap: 12px;
        font-size: 10px;
        margin-top: 16px;
    }
}
@media (max-width: 1100px) {
    .wide {
        width: calc(100% - 56px);
    }
    .header-inner {
        gap: 26px;
    }
    .desktop-nav {
        gap: 20px;
    }
    .header-actions {
        gap: 20px;
    }
    .hero-copy {
        width: 53%;
    }
    .hero h1 {
        font-size: var(--hero-title-size);
    }
    .output-gallery {
        left: 56%;
        width: 48%;
    }
    .section {
        padding-block: 80px;
    }
    .workflow-inner,
    .companion-inner,
    .faq-inner {
        gap: 55px;
    }
    .use-case-grid {
        gap: 40px;
    }
    .use-case-grid article + article {
        padding-left: 40px;
    }
    .output-inner {
        gap: 45px;
    }
    .feature-grid {
        gap: 0 30px;
    }
    .brand {
        font-size: 23px;
    }
    .brand img {
        width: 37px;
    }
}
@media (max-width: 800px) {
    .desktop-nav {
        display: none;
    }
    .header-inner {
        display: flex;
        height: 70px;
    }
    .menu-toggle {
        display: inline-flex;
    }
    .hero-inner {
        min-height: 0;
        display: block;
    }
    .hero-copy {
        width: 100%;
        padding: 48px 0 28px;
        max-width: 640px;
    }
    .hero h1 {
        font-size: var(--hero-title-size);
    }
    .hero-description {
        max-width: 500px;
    }
    .output-gallery {
        position: relative;
        left: 0;
        top: 0;
        width: 100%;
        height: 340px;
        margin-top: 16px;
    }
    .demo-section {
        padding-top: 65px;
    }
    .section-heading > p:not(.eyebrow) {
        font-size: var(--cuepath-type-lead);
    }
    .demo-tabs {
        gap: 20px;
    }
    .feature-grid {
        grid-template-columns: 1fr 1fr;
    }
    .workflow-inner {
        grid-template-columns: 1fr;
        gap: 40px;
    }
    .workflow-steps {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 24px;
    }
    .workflow-steps li {
        display: block;
        border: 0 !important;
        padding: 0 !important;
    }
    .workflow-steps > li > span {
        display: block;
        margin-bottom: 20px;
    }
    .workflow-steps h3 {
        font-family: var(--cuepath-font-display);
        font-weight: var(--cuepath-weight-secondary);
        letter-spacing: normal;
        font-size: var(--cuepath-type-card-title);
    }
    .workflow-steps p {
        font-size: 13px;
    }
    .output-inner {
        grid-template-columns: 1fr;
        gap: 45px;
    }
    .output-visual {
        max-width: 560px;
    }
    .output-inner > div:last-child {
        max-width: 600px;
    }
    .companion-inner {
        gap: 40px;
        grid-template-columns: 1fr 1fr;
    }
    .phone-capture {
        width: 235px;
    }
    .companion-points span {
        align-items: flex-start;
    }
    .faq-inner {
        grid-template-columns: 1fr;
        gap: 25px;
    }
    .faq-inner > div > p:not(.eyebrow) {
        max-width: 500px;
    }
    .faq-list details:first-child {
        padding-top: 20px;
    }
    .plan {
        padding: 27px;
    }
    .plan-price {
        font-size: var(--cuepath-type-price);
    }
    .use-case-grid h3 {
        font-size: var(--cuepath-type-card-title);
    }
    .use-case-grid p {
        min-height: 125px;
    }
}
@media (max-width: 560px) {
    .hero-button {
        min-height: 44px;
        min-width: 150px;
        font-size: 14px;
    }
    .demo-section .section-heading > p {
        font-size: var(--cuepath-type-lead);
    }
    .wide {
        width: calc(100% - 40px);
    }
    .section {
        padding-block: 62px;
    }
    .header-actions {
        gap: 10px;
    }
    .brand {
        font-size: 21px;
        gap: 7px;
    }
    .brand img {
        width: 35px;
        height: 32px;
    }
    .header-actions .button-small {
        font-size: 11px;
        padding: 8px 12px;
        min-height: var(--cuepath-button-touch-size);
    }
    .sign-in {
        font-size: 11px;
    }
    .menu-toggle {
        padding: 5px;
    }
    .header-inner {
        gap: 12px;
        height: 66px;
    }
    .hero-copy {
        padding-top: 40px;
    }
    .hero h1 {
        font-size: var(--hero-title-size);
        line-height: 1.14;
        margin-bottom: 26px;
        letter-spacing: -0.028em;
    }
    .eyebrow {
        font-size: 9px;
        letter-spacing: 0.11em;
        margin-bottom: 24px !important;
    }
    .hero-description {
        font-size: var(--cuepath-type-lead);
        max-width: 340px;
        margin-bottom: 30px !important;
    }
    .output-gallery {
        height: 240px;
        margin-top: 12px;
    }
    .hero {
        padding-bottom: 0;
    }

    .demo-section h2 {
        font-size: var(--cuepath-type-display);
    }
    .section-heading {
        margin-bottom: 30px;
    }
    .section-heading > p:not(.eyebrow) {
        font-size: var(--cuepath-type-lead);
        line-height: 1.6;
    }
    .demo-panel {
        border-radius: 7px;
    }
    .demo-tabs {
        gap: 8px 12px;
        margin-top: 19px;
        flex-wrap: wrap;
    }
    .demo-tabs button {
        font-size: 11px;
        padding: 9px 5px 12px;
        white-space: nowrap;
    }
    .demo-caption {
        font-size: 11px;
        max-width: 320px;
        margin: 16px auto 0 !important;
    }
    .use-case-grid {
        grid-template-columns: 1fr;
        gap: 40px;
        margin-top: 32px;
    }
    .use-case-grid article + article {
        padding: 35px 0 0;
        border-left: 0;
        border-top: 1px solid var(--cuepath-border);
    }
    .use-case-grid p {
        min-height: 0;
        font-size: 14px;
    }
    .case-number {
        font-size: 10px;
        margin-bottom: 17px;
    }
    .use-case-grid h3 {
        font-size: var(--cuepath-type-card-title);
    }
    .use-case-grid img {
        margin-block: 22px;
    }
    .workflow-steps {
        grid-template-columns: 1fr;
        gap: 0;
    }
    .workflow-steps li {
        display: flex;
        border-bottom: 1px solid var(--cuepath-border-on-brand) !important;
        padding: 22px 0 !important;
        gap: 22px;
    }
    .workflow-steps li:first-child {
        padding-top: 0 !important;
    }
    .workflow-steps li:last-child {
        border: 0 !important;
        padding-bottom: 0 !important;
    }
    .workflow-steps > li > span {
        margin: 0;
    }
    .workflow-steps p {
        font-size: 14px;
    }
    .heading-row {
        display: block;
    }
    .heading-row .text-link {
        margin-top: 12px;
    }
    .feature-grid {
        grid-template-columns: 1fr;
        gap: 0;
        margin-top: 30px;
    }
    .feature-grid article {
        position: relative;
        padding: 24px 0 15px 44px;
    }
    .feature-grid svg {
        position: absolute;
        left: 0;
        top: 27px;
        width: 23px;
    }
    .feature-grid h3 {
        font-size: var(--cuepath-type-card-title);
    }
    .feature-grid p {
        font-size: 13px;
        max-width: none;
        margin-bottom: 15px;
    }
    .feature-footnote {
        font-size: 11px;
    }
    .companion-inner {
        grid-template-columns: 1fr;
    }
    .companion-inner > div > p:not(.eyebrow) {
        font-size: 14px;
    }
    .phone-capture {
        width: 260px;
        margin-top: 5px;
    }
    .plan-grid {
        grid-template-columns: 1fr;
        gap: 22px;
    }
    .plan {
        padding: 28px;
    }
    .plan-price {
        font-size: var(--cuepath-type-price);
    }
    .billing-toggle button {
        padding: 10px 16px;
    }
    .billing-toggle span {
        font-size: 9px;
    }
    .pricing-link {
        font-size: 13px;
    }
    .faq-list summary {
        font-size: 14px;
    }
    .faq-list details p {
        font-size: 13px;
    }
    .closing h2 {
        font-size: var(--cuepath-type-section);
    }
    .closing > div > p:not(.eyebrow) {
        font-size: 14px;
    }
    .footer-grid {
        grid-template-columns: 1fr 1fr;
        gap: 35px;
    }
    .footer-brand {
        grid-column: 1/-1;
    }
    .footer-bottom {
        flex-direction: column;
        gap: 8px;
    }
    .site-footer {
        padding-top: 45px;
    }
    .text-link {
        font-size: 13px;
    }
}
@media (max-width: 360px) {
    .wide {
        width: calc(100% - 32px);
    }
    .header-actions {
        gap: 7px;
    }
    .sign-in {
        display: none;
    }
    .hero h1 {
        font-size: var(--hero-title-size);
    }
    .demo-tabs {
        gap: 5px;
    }
    .demo-tabs button {
        font-size: 10px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .gallery-track {
        animation: none;
    }
    .hero-motion-toggle {
        display: none;
    }
    .landing * {
        scroll-behavior: auto !important;
        transition: none !important;
    }
    .button:hover {
        transform: none;
    }
}
@media (pointer: coarse), (max-width: 600px) {
    .landing .button,
    .landing .hero-motion-toggle,
    .landing .menu-toggle {
        min-height: var(--cuepath-button-touch-size);
    }
    .landing .menu-toggle {
        min-width: var(--cuepath-button-touch-size);
    }
}
</style>
