<script setup>
import {
    computed,
    ref,
    watch,
    onMounted,
    onBeforeUnmount,
    nextTick,
} from "vue";
import { slidePalette } from "../lib/word-slide-style";
const props = defineProps({
    metadata: { type: Object, required: true },
    page: { type: Number, default: 1 },
});
const emit = defineEmits(["ready", "overflow", "error"]);
const container = ref(null),
    body = ref(null),
    sheet = ref(null),
    scale = ref(1);
const slide = computed(
    () =>
        props.metadata.slides?.[props.page - 1] || {
            title: "",
            layout: "content",
            blocks: [],
        },
);
const texts = computed(() =>
    (slide.value.blocks || []).filter((block) => block.type === "text"),
);
const imageBlock = computed(() =>
    (slide.value.blocks || []).find((block) => block.type === "image"),
);
const image = computed(
    () =>
        props.metadata.assets?.[slide.value.image_ref || imageBlock.value?.ref],
);
const cover = computed(() =>
    ["cover", "cover-image", "image-background"].includes(slide.value.layout),
);
const background = computed(
    () =>
        slide.value.layout === "image-background" ||
        (slide.value.layout === "cover-image" &&
            slide.value.cover_style === "background"),
);
const palette = computed(() => slidePalette(props.metadata));
let observer;
async function ready() {
    const target = slide.value;
    await nextTick();
    if (document.fonts?.ready) await document.fonts.ready;
    if (!body.value) return;
    let imageError = false;
    await Promise.all(
        [...sheet.value.querySelectorAll("img")].map(async (image) => {
            try {
                await image.decode();
            } catch {
                imageError = true;
            }
        }),
    );
    if (!body.value) return;
    if (slide.value !== target) return;
    const bounds = body.value.getBoundingClientRect();
    const overflow =
        body.value.scrollHeight > body.value.clientHeight + 1 ||
        [...body.value.querySelectorAll("h2,p,figure,.paragraph")].some(
            (el) =>
                el.getBoundingClientRect().bottom > bounds.bottom + 1 ||
                el.scrollWidth > el.clientWidth + 1,
        );
    emit("overflow", { id: slide.value.id, overflow, imageError });
    if (imageError)
        emit("error", "A presentation image or logo could not load.");
    else emit("ready");
}
onMounted(() => {
    observer = new ResizeObserver(([entry]) => {
        scale.value = Math.min(
            entry.contentRect.width / 1920,
            entry.contentRect.height / 1080,
        );
        ready();
    });
    observer.observe(container.value);
    ready();
});
watch(() => [props.metadata, props.page], ready, { deep: true });
onBeforeUnmount(() => observer?.disconnect());
</script>
<template>
    <div ref="container" class="native-presentation" :style="palette">
        <div
            ref="sheet"
            class="native-sheet"
            :class="[
                metadata.template || 'editorial',
                slide.layout,
                {
                    cover,
                    'image-backdrop': background,
                    centered: slide.layout === 'image-background',
                },
            ]"
            :style="{ transform: `translate(-50%,-50%) scale(${scale})` }"
        >
            <div v-if="background && image" class="backdrop">
                <img :src="image.url" alt="" @load="ready" />
                <div class="scrim"></div>
            </div>
            <header>
                <span>{{ metadata.title || "" }}</span><img
                    v-if="metadata.logo_url"
                    class="account-logo"
                    :src="metadata.logo_url"
                    alt="Account logo"
                    @load="ready"
                />
            </header>
            <main
                ref="body"
                :class="{
                    'has-image': !!image && !background,
                    'has-list': texts.some((block) => block.list),
                }"
            >
                <div class="copy">
                    <div
                        v-if="cover"
                        class="cover-rule"
                        aria-hidden="true"
                    ></div>
                    <h2 v-if="slide.title">{{ slide.title }}</h2>
                    <div class="paragraphs">
                        <div
                            v-for="(block, index) in texts"
                            :key="index"
                            class="paragraph"
                            :class="{
                                subheading: block.heading,
                                list: !!block.list,
                                caption: block.role === 'caption',
                            }"
                            :style="
                                block.list
                                    ? {
                                          paddingLeft: `${(block.list.level || 0) * 48}px`,
                                      }
                                    : undefined
                            "
                        >
                            <span v-if="block.list" class="list-label">{{
                                block.list.label || "•"
                            }}</span>
                            <p>
                                <span
                                    v-for="(run, i) in block.runs"
                                    :key="i"
                                    :class="{
                                        bold: run.bold,
                                        italic: run.italic,
                                    }"
                                    >{{ run.text }}</span
                                >
                            </p>
                        </div>
                    </div>
                </div>
                <figure v-if="image && !background">
                    <img
                        :src="image.url"
                        :alt="imageBlock?.alt || ''"
                        @load="ready"
                    />
                    <figcaption v-if="imageBlock?.caption?.length">
                        <span
                            v-for="(run, i) in imageBlock.caption"
                            :key="i"
                            :class="{ bold: run.bold, italic: run.italic }"
                            >{{ run.text }}</span
                        >
                    </figcaption>
                </figure>
            </main>
            <footer>
                <span>{{ metadata.account_name || "" }}</span><span
                    >{{ page }} / {{ metadata.slides?.length || 1 }}</span
                >
            </footer>
        </div>
    </div>
</template>
<style scoped>
.native-presentation {
    position: relative;
    width: 100%;
    height: 100%;
    overflow: hidden;
    background: var(--slide-paper);
    color: var(--slide-ink);
}
.native-sheet {
    position: absolute;
    top: 50%;
    left: 50%;
    width: 1920px;
    height: 1080px;
    padding: 84px 112px 48px;
    box-sizing: border-box;
    display: grid;
    grid-template-rows: 80px minmax(0, 1fr) 52px;
    gap: 40px;
    background: var(--slide-paper);
    color: var(--slide-ink);
    font-family: Arial, Helvetica, sans-serif;
    transform-origin: center;
}
.native-sheet * {
    box-sizing: border-box;
}
header,
footer {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 36px;
    color: var(--slide-muted);
}
header > span {
    font-size: 30px;
    text-transform: uppercase;
    letter-spacing: 0.12em;
    max-width: 1450px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.account-logo {
    width: 80px;
    height: 80px;
    object-fit: contain;
    background: var(--slide-paper);
}
main {
    position: relative;
    z-index: 1;
    min-height: 0;
    display: flex;
    align-items: center;
}
.copy {
    width: 100%;
    min-width: 0;
}
h2 {
    margin: 0 0 40px;
    font:
        400 92px/1.12 Georgia,
        "Times New Roman",
        serif;
    letter-spacing: -0.025em;
    overflow-wrap: anywhere;
    color: var(--slide-ink);
}
.paragraphs {
    display: flex;
    flex-direction: column;
    gap: 28px;
}
p {
    margin: 0;
    font-size: 48px;
    line-height: 1.42;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    color: var(--slide-ink);
}
.bold {
    font-weight: 700;
}
.italic {
    font-style: italic;
}
.subheading p {
    font-size: 54px;
    font-weight: 600;
}
.paragraph.list {
    display: flex;
    gap: 24px;
}
.list-label {
    font-size: 48px;
    line-height: 1.42;
    min-width: 44px;
    flex-shrink: 0;
    font-weight: 600;
}
.paragraph.list p {
    flex: 1;
    min-width: 0;
}
footer {
    font-size: 28px;
    border-top: 1px solid var(--slide-rule);
    padding-top: 18px;
}
.cover h2 {
    font-size: 144px;
    max-width: 1450px;
    margin-bottom: 36px;
}
.cover p {
    font-size: 54px;
    color: var(--slide-muted);
}
.cover-rule {
    height: 10px;
    width: 160px;
    background: var(--slide-accent);
    margin-bottom: 36px;
}
.has-image {
    display: grid;
    grid-template-columns: 1.1fr 1fr;
    gap: 70px;
}
.has-image h2 {
    font-size: 78px;
}
.has-image p {
    font-size: 46px;
}
.cover.has-image h2 {
    font-size: 112px;
}
figure {
    margin: 0;
    min-width: 0;
    min-height: 0;
    max-height: 100%;
    display: flex;
    flex-direction: column;
    gap: 18px;
}
figure > img {
    display: block;
    width: 100%;
    max-height: 470px;
    object-fit: contain;
    background: var(--slide-tint);
}
figcaption {
    font-size: 30px;
    line-height: 1.4;
    color: var(--slide-muted);
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}
.cover-image .has-image h2 {
    font-size: 112px;
}
.cover-image .has-image p {
    font-size: 46px;
}
.cover-image figure > img {
    max-height: 540px;
}
.backdrop {
    position: absolute;
    inset: 0;
}
.backdrop > img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    background: var(--slide-tint);
}
.scrim {
    position: absolute;
    inset: 0;
    background: linear-gradient(
        90deg,
        var(--slide-paper),
        color-mix(in srgb, var(--slide-paper) 94%, transparent) 48%,
        color-mix(in srgb, var(--slide-paper) 12%, transparent)
    );
}
.image-backdrop .copy {
    max-width: 1040px;
}
.image-backdrop h2 {
    font-size: 130px;
}
.image-backdrop p {
    font-size: 50px;
}
.image-backdrop footer {
    background: color-mix(in srgb, var(--slide-paper) 94%, transparent);
}
.centered .scrim {
    background: color-mix(
        in srgb,
        var(--slide-paper) var(--slide-overlay),
        transparent
    );
}
.centered .copy {
    max-width: none;
    text-align: center;
}
.centered .cover-rule {
    margin-left: auto;
    margin-right: auto;
}
.centered h2 {
    max-width: none;
    font-size: 140px;
}
.centered .paragraphs {
    max-width: 1400px;
    margin: auto;
}
.centered p {
    color: var(--slide-ink);
}
.signal {
    padding-left: 150px;
}
.signal:before {
    content: "";
    position: absolute;
    left: 0;
    top: 0;
    bottom: 0;
    width: 36px;
    background: var(--slide-accent);
}
.signal h2 {
    font-family: Arial, Helvetica, sans-serif;
    font-weight: 750;
    letter-spacing: -0.045em;
}
.signal .cover-rule {
    display: none;
}
.signal.centered:before {
    display: none;
}
.signal.centered .cover-rule {
    display: block;
}
.signal.lists .paragraph.list {
    border-bottom: 1px solid var(--slide-rule);
    padding-top: 20px;
    padding-bottom: 20px;
}
.signal.lists .list-label {
    min-width: 60px;
}
.signal.content-list .paragraphs {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 40px;
}
.signal.content-list .paragraph:not(.list) {
    grid-column: 1/-1;
}
.signal.content-list .list {
    display: block;
    border-top: 7px solid var(--slide-accent);
    padding-top: 24px;
}
.signal.content-list .list-label {
    display: block;
    margin-bottom: 12px;
}
.signal.content-list .list p {
    font-size: 42px;
}
</style>
