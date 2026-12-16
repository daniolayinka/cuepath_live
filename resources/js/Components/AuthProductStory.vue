<script setup>
import { computed, ref } from "vue";
import {
    BookOpen,
    Music2,
    UserRound,
    Mic,
    Video,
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
const selected = ref(0);
const inputType = ref(0);
const ready = ref({});
const scenarioDefaults = [
    {
        key: "scripture",
        label: "Scripture",
        icon: BookOpen,
        image: "/marketing/landing/output-scripture.webp",
        alt: "A Scripture passage prepared for the audience screen",
        title: "Give every passage room to speak.",
        text: "Find a passage. Prepare the next verse. Choose when it goes live.",
    },
    {
        key: "lyrics",
        label: "Lyrics",
        icon: Music2,
        image: "/marketing/landing/studio-songs.webp",
        alt: "The CuePath song library with lyrics ready in Preview",
        title: "Stay with the song.",
        text: "Keep your lyrics ready and move to the next verse on your terms.",
    },
    {
        key: "live_graphics",
        label: "Live Graphics",
        icon: UserRound,
        image: "/marketing/landing/output-speaker.webp",
        alt: "A speaker name and role presented as a lower third",
        title: "Make every introduction count.",
        text: "Prepare names and roles, then give each speaker their moment.",
    },
    {
        key: "transcription",
        label: "Live transcription",
        icon: Mic,
        image: "/marketing/landing/studio-transcription.jpg",
        alt: "CuePath transcription audio setup with a saved transcript and text in Preview",
        title: "Turn spoken words into the next cue.",
        text: "Capture supported audio, review the words and choose what to present.",
    },
    {
        key: "live_inputs",
        label: "Live Inputs",
        icon: Video,
        title: "Your sources. One clear workflow.",
        text: "Bring a picture beneath your graphics. Manage Main audio separately.",
    },
];
const scenarios = computed(() =>
    scenarioDefaults.map((scenario) => ({
        ...scenario,
        image: imageFor(scenario.key, scenario.image),
        alt: altFor(scenario.key, scenario.alt),
    })),
);
const inputDefaults = [
    {
        key: "capture_card",
        label: "Capture card",
        icon: Camera,
        source: "Camera / capture card",
        middle: "Preview picture",
        destination: "Live background",
        text: "Prepare a compatible camera or capture device as a background beneath your graphics.",
    },
    {
        key: "remote_link",
        label: "Remote link",
        icon: Link2,
        source: "VDO.Ninja receiver",
        middle: "Preview picture",
        destination: "Live background",
        text: "Bring in a supported VDO.Ninja receiver link. Keep graphics above the picture.",
    },
    {
        key: "audio_input",
        label: "Audio input",
        icon: AudioLines,
        source: "Mic / sound card",
        middle: "Main audio",
        destination: "Programme audio",
        text: "Select Main audio independently of the picture. Local Listen stays separate from Programme.",
    },
];
const inputs = computed(() =>
    inputDefaults.map((input) => ({
        ...input,
        image: imageFor(input.key),
        alt: altFor(input.key, `${input.label} in CuePath`),
    })),
);
const current = computed(() => scenarios.value[selected.value]);
const source = computed(() => inputs.value[inputType.value]);
const showSourceImage = computed(
    () => !!source.value.image && ready.value[source.value.image],
);
const selectScenario = (index) => {
    selected.value = index;
};
const moveScenario = (event, index) => {
    const keys = {
        ArrowRight: (index + 1) % scenarios.value.length,
        ArrowLeft:
            (index + scenarios.value.length - 1) % scenarios.value.length,
        Home: 0,
        End: scenarios.value.length - 1,
    };
    if (!(event.key in keys)) return;
    event.preventDefault();
    selectScenario(keys[event.key]);
    event.currentTarget.parentElement
        .querySelectorAll('[role="tab"]')
        [selected.value].focus();
};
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
            <span aria-hidden="true"></span> FROM CUE TO SCREEN.
        </p>
        <div class="auth-story-copy">
            <h2 id="auth-story-title">{{ story.heading }}</h2>
            <p>Prepare privately. Present when you are ready.</p>
        </div>
        <ol class="cue-workflow" aria-label="The CuePath workflow">
            <li><span>01</span> Prepare</li>
            <li><span>02</span> Preview</li>
            <li><span>03</span> Live</li>
        </ol>
        <div class="cue-demo">
            <div class="cue-screen-top">
                <span
                    ><Monitor :size="14" aria-hidden="true" /> Explore your next
                    cue</span
                ><span>{{ String(selected + 1).padStart(2, "0") }} / 05</span>
            </div>
            <div
                class="cue-stage"
                id="auth-cue-panel"
                role="tabpanel"
                :aria-labelledby="`auth-cue-${selected}`"
                tabindex="0"
            >
                <template
                    v-for="(scenario, index) in scenarios"
                    :key="scenario.label"
                >
                    <img
                        v-if="scenario.image"
                        :src="scenario.image"
                        :alt="index === selected ? scenario.alt : ''"
                        :aria-hidden="index !== selected"
                        :class="{
                            'cue-visible':
                                selected === index && ready[scenario.image],
                        }"
                        width="1460"
                        height="808"
                        decoding="async"
                        @load="ready[scenario.image] = true"
                        @error="failed[scenario.image] = true"
                    />
                </template>
                <div
                    v-if="selected < 4 && !ready[current.image]"
                    class="cue-loading"
                    role="status"
                >
                    {{
                        failed[current.image]
                            ? "This example is unavailable. Choose another scenario."
                            : "Preparing this example…"
                    }}
                </div>
                <template v-for="(input, index) in inputs" :key="input.key">
                    <img
                        v-if="input.image"
                        class="cue-source-image"
                        :key="input.image"
                        :src="input.image"
                        :alt="
                            selected === 4 && inputType === index
                                ? input.alt
                                : ''
                        "
                        :aria-hidden="selected !== 4 || inputType !== index"
                        :class="{
                            'cue-visible':
                                selected === 4 &&
                                inputType === index &&
                                ready[input.image],
                        }"
                        width="1460"
                        height="808"
                        decoding="async"
                        @load="ready[input.image] = true"
                        @error="failed[input.image] = true"
                    />
                </template>
                <div
                    class="input-routing"
                    :class="{
                        'cue-visible': selected === 4 && !showSourceImage,
                    }"
                    :aria-hidden="selected !== 4 || showSourceImage"
                >
                    <p class="routing-eyebrow">SOURCE ROUTING</p>
                    <div class="routing-path">
                        <div>
                            <component
                                :is="source.icon"
                                :size="28"
                                aria-hidden="true"
                            /><strong>{{ source.source }}</strong>
                        </div>
                        <ArrowRight :size="18" aria-hidden="true" />
                        <div>
                            <Monitor :size="28" aria-hidden="true" /><strong>{{
                                source.middle
                            }}</strong>
                        </div>
                        <ArrowRight :size="18" aria-hidden="true" />
                        <div class="routing-destination">
                            <component
                                :is="inputType === 2 ? AudioLines : Video"
                                :size="28"
                                aria-hidden="true"
                            /><strong>{{ source.destination }}</strong>
                        </div>
                    </div>
                    <p class="routing-detail">{{ source.text }}</p>
                </div>
                <div
                    class="input-choices"
                    v-if="selected === 4"
                    role="group"
                    aria-label="Live input sources"
                >
                    <button
                        v-for="(input, index) in inputs"
                        :key="input.label"
                        type="button"
                        :aria-pressed="inputType === index"
                        @click="inputType = index"
                    >
                        <component
                            :is="input.icon"
                            :size="14"
                            aria-hidden="true"
                        />{{ input.label }}
                    </button>
                </div>
            </div>
            <div
                class="cue-selector"
                role="tablist"
                aria-label="Explore CuePath scenarios"
            >
                <button
                    v-for="(scenario, index) in scenarios"
                    :key="scenario.label"
                    type="button"
                    role="tab"
                    :id="`auth-cue-${index}`"
                    aria-controls="auth-cue-panel"
                    :aria-selected="selected === index"
                    :tabindex="selected === index ? 0 : -1"
                    @click="selectScenario(index)"
                    @keydown="moveScenario($event, index)"
                >
                    <component
                        :is="scenario.icon"
                        :size="18"
                        aria-hidden="true"
                    /><span>{{ scenario.label }}</span>
                </button>
            </div>
        </div>
        <div class="cue-description" aria-live="polite" aria-atomic="true">
            <h3>{{ current.title }}</h3>
            <p>{{ current.text }}</p>
        </div>
        <p class="auth-story-foot">Your content. Your timing.</p>
    </aside>
</template>

<style scoped>
.auth-product-story {
    position: sticky;
    top: 0;
    height: 100dvh;
    min-width: 0;
    padding: clamp(24px, 3vw, 42px);
    background: var(--cuepath-navy);
    color: var(--cuepath-white);
    display: flex;
    flex-direction: column;
    justify-content: flex-start;
    gap: 18px;
    font-family: Inter, Arial, sans-serif;
}
.auth-eyebrow {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    font-size: 10px;
    font-weight: 600;
    letter-spacing: 0.13em;
    color: var(--cuepath-on-brand-muted);
}
.auth-eyebrow span {
    width: 6px;
    height: 6px;
    background: var(--cuepath-lime);
    border-radius: 50%;
}
.auth-story-copy h2 {
    margin: 0 0 10px;
    font:
        700 clamp(25px, 2.4vw, 34px)/1.2 "CuePath Display",
        sans-serif;
    white-space: pre-line;
    letter-spacing: -0.02em;
}
.auth-story-copy p {
    margin: 0;
    font-size: 13px;
    line-height: 1.6;
    color: var(--cuepath-on-brand-muted);
}
.cue-workflow {
    list-style: none;
    padding: 0;
    margin: 0;
    display: flex;
    gap: 22px;
}
.cue-workflow li {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
}
.cue-workflow li:not(:last-child)::after {
    content: "";
    width: clamp(12px, 2vw, 34px);
    height: 1px;
    margin-left: 8px;
    background: var(--cuepath-border-on-brand);
}
.cue-workflow span {
    color: var(--cuepath-lime);
    font-size: 10px;
}
.cue-demo {
    border: 1px solid var(--cuepath-border-on-brand);
    border-radius: 14px;
    overflow: hidden;
    box-shadow: 0 18px 40px var(--cuepath-shadow);
    flex: 1;
    min-height: 250px;
    display: flex;
    flex-direction: column;
}
.cue-screen-top {
    flex: none;
    display: flex;
    justify-content: space-between;
    padding: 12px 16px;
    gap: 12px;
    font-size: 10px;
    color: var(--cuepath-on-brand-muted);
}
.cue-screen-top > span:first-child {
    display: flex;
    align-items: center;
    gap: 8px;
}
.cue-stage {
    position: relative;
    flex: 1;
    min-height: 0;
    background: var(--cuepath-navy);
    isolation: isolate;
}
.cue-stage > img,
.input-routing {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: contain;
    opacity: 0;
    transition: opacity 280ms ease-in-out;
    pointer-events: none;
}
.cue-stage > img.cue-source-image {
    height: calc(100% - 54px);
}
.cue-stage > .cue-visible {
    opacity: 1;
}
.input-routing.cue-visible {
    pointer-events: auto;
}
.cue-loading {
    position: absolute;
    inset: 0;
    display: grid;
    place-items: center;
    color: var(--cuepath-on-brand-muted);
    font-size: 12px;
}
.cue-selector {
    flex: none;
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    border-top: 1px solid var(--cuepath-border-on-brand);
}
.cue-selector button {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 14px 5px;
    border: 0;
    border-bottom: 3px solid transparent;
    background: transparent;
    color: var(--cuepath-on-brand-muted);
    cursor: pointer;
    font:
        11px/1.35 Inter,
        sans-serif;
    text-align: center;
}
.cue-selector button[aria-selected="true"] {
    color: var(--cuepath-lime);
    background: color-mix(in srgb, var(--cuepath-periwinkle) 14%, transparent);
    border-bottom-color: var(--cuepath-lime);
}
.cue-selector button:hover {
    background: color-mix(in srgb, var(--cuepath-periwinkle) 18%, transparent);
}
.cue-description {
    min-height: 61px;
}
.cue-description h3 {
    margin: 0 0 6px;
    font:
        600 14px/1.4 Inter,
        sans-serif;
}
.cue-description p {
    margin: 0;
    font-size: 12px;
    line-height: 1.65;
    color: var(--cuepath-on-brand-muted);
    max-width: 500px;
}
.input-routing {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: clamp(10px, 2vw, 24px);
    padding: 20px 20px 64px;
}
.routing-eyebrow {
    margin: 0;
    color: var(--cuepath-periwinkle);
    font-size: 9px;
    letter-spacing: 0.15em;
}
.routing-path {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    width: 100%;
}
.routing-path > div {
    display: flex;
    align-items: center;
    flex-direction: column;
    gap: 14px;
    width: 28%;
    max-width: 150px;
    padding: 20px 8px;
    border: 1px solid var(--cuepath-border-on-brand);
    border-radius: 12px;
}
.routing-path strong {
    font-size: 11px;
    font-weight: 500;
    text-align: center;
}
.routing-path > svg {
    flex: none;
    color: var(--cuepath-periwinkle);
}
.routing-path .routing-destination {
    border-color: var(--cuepath-lime);
    color: var(--cuepath-lime);
}
.routing-detail {
    margin: 0;
    max-width: 440px;
    font-size: 11px;
    line-height: 1.65;
    text-align: center;
    color: var(--cuepath-on-brand-muted);
}
.input-choices {
    position: absolute;
    bottom: 12px;
    left: 12px;
    right: 12px;
    z-index: 2;
    background: var(--cuepath-navy);
    justify-content: center;
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
.input-choices button {
    border: 1px solid var(--cuepath-border-on-brand);
    background: transparent;
    color: var(--cuepath-white);
    padding: 9px 12px;
    border-radius: 30px;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 7px;
    font:
        11px Inter,
        sans-serif;
    min-height: 36px;
}
.input-choices button[aria-pressed="true"] {
    background: var(--cuepath-lime);
    color: var(--cuepath-ink);
    border-color: var(--cuepath-lime);
}
.auth-story-foot {
    margin: 0;
    font-size: 10px;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--cuepath-on-brand-muted);
}
:is(button, .cue-stage):focus-visible {
    outline: 3px solid var(--cuepath-periwinkle);
    outline-offset: -4px;
}
@media (min-width: 1500px) {
    .cue-demo {
        max-width: 750px;
    }
}
@media (max-height: 760px) and (min-width: 901px) {
    .auth-product-story {
        gap: 14px;
        padding-block: 22px;
    }
    .auth-story-copy h2 {
        font-size: 26px;
    }
    .auth-story-foot {
        display: none;
    }
    .cue-description {
        min-height: 52px;
    }
    .cue-selector button {
        padding-block: 10px;
    }
}
@media (max-width: 1100px) {
    .cue-workflow {
        gap: 12px;
    }
    .cue-workflow li {
        font-size: 11px;
        gap: 6px;
    }
    .cue-selector button {
        font-size: 10px;
    }
    .routing-path {
        gap: 6px;
    }
}
@media (max-width: 900px) {
    .auth-product-story {
        display: none;
    }
}
@media (prefers-reduced-motion: reduce) {
    .cue-stage > img,
    .input-routing {
        transition: none;
    }
}
</style>
