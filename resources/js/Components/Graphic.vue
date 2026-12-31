<script setup>
import BibleAttribution from "./BibleAttribution.vue";
import { computed, watch } from "vue";
import { trackBibleView } from "../lib/bibleTracking";
import { fitsText } from "../lib/graphics";
const props = defineProps({ snapshot: Object });
const s = computed(() => props.snapshot);
watch(
    () =>
        JSON.stringify([
            s.value.kind,
            s.value.body,
            s.value.reference,
            s.value.fums_token,
        ]),
    () => {
        if (s.value.kind === "bible") trackBibleView(s.value.fums_token);
    },
    { immediate: true },
);
const partial = computed(() => ["left", "right"].includes(s.value.layout));
const fontSize = computed(() => {
    if (s.value.kind === "song") {
        const quarter = s.value.layout === "quarter";
        const edge = partial.value ? 17 : 20;
        const width = partial.value ? 926 : quarter ? 1886 : 1880;
        const height =
            (quarter ? 251 : 1080 - 2 * edge) -
            (s.value.reference ? (quarter ? 84 : 100) : 0);
        return fitsText(s.value.body, width, height, s.value.font_size || 86);
    }
    return fitsText(
        s.value.body,
        partial.value ? 730 : 1600,
        s.value.layout === "quarter"
            ? s.value.kind === "bible"
                ? 105
                : 160
            : partial.value
              ? s.value.kind === "bible"
                  ? 600
                  : 690
              : 660,
        s.value.font_size || 86,
    );
});
</script>
<template>
    <div
        class="graphic"
        :class="[`kind-${s.kind}`, `layout-${s.layout}`]"
        :style="{
            '--bg': s.transparent ? 'transparent' : s.background,
            '--fg': s.foreground,
            '--accent': s.accent,
            '--text-align':
                s.text_align || (s.kind === 'lower_third' ? 'left' : 'center'),
            '--text-style': s.italic ? 'italic' : 'normal',
            '--text-weight':
                s.bold === false ? 400 : s.kind === 'lower_third' ? 700 : 600,
        }"
    >
        <div v-if="s.kind === 'lower_third'" class="tag">
            <div v-if="s.template === 'logo' && s.logo_url" class="tag-logo">
                <img :src="s.logo_url" alt="" />
            </div>
            <div class="tag-copy">
                <div
                    class="tag-name"
                    :style="{
                        fontSize: `${fitsText(s.name, 1320, 110, s.font_size || 80, 36)}px`,
                    }"
                >
                    {{ s.name }}
                </div>
                <div
                    v-if="s.subtitle"
                    class="tag-subtitle"
                    :style="{
                        fontSize: `${fitsText(s.subtitle, 1310, 75, 36, 22)}px`,
                    }"
                >
                    {{ s.subtitle }}
                </div>
            </div>
        </div>
        <div v-else class="text-card">
            <div
                v-if="s.kind === 'bible' && s.columns?.length === 2"
                class="scripture-columns"
            >
                <section v-for="(column, i) in s.columns" :key="i">
                    <div
                        class="card-body"
                        :style="{
                            fontSize:
                                fitsText(
                                    column.body,
                                    partial ? 365 : 780,
                                    s.layout === 'quarter' ? 100 : 550,
                                    s.font_size || 86,
                                    14,
                                ) + 'px',
                        }"
                    >
                        {{ column.body }}
                    </div>
                    <div class="card-reference">{{ column.reference }}</div>
                </section>
            </div>
            <div v-else class="card-content">
                <div class="card-body" :style="{ fontSize: `${fontSize}px` }">
                    {{ s.body }}
                </div>
                <div v-if="s.reference" class="card-reference">
                    {{ s.reference }}
                </div>
            </div>
            <div v-if="s.kind !== 'song'" class="card-accent"></div>
            <footer
                v-if="s.kind === 'bible' && s.columns?.length === 2"
                class="bible-copyright scripture-columns scripture-credits"
            >
                <BibleAttribution v-for="(column, i) in s.columns" :key="i" :credit="column" />
            </footer>
            <div
                v-else-if="s.kind === 'bible' && s.copyright"
                class="bible-copyright"
            >
                <BibleAttribution :credit="s" />
            </div>
        </div>
    </div>
</template>

<style scoped>
.scripture-columns {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 40px;
}
.scripture-columns section {
    min-width: 0;
    text-align: var(--text-align);
}
.kind-bible .bible-copyright {
    bottom: 12px;
    font-size: 12px;
}
.kind-bible .scripture-credits {
    inset-inline: 0;
    padding-inline: inherit;
    align-items: end;
    text-align: var(--text-align);
    overflow-wrap: anywhere;
    font-size: 12px;
    line-height: 1.2;
}
.scripture-columns .card-reference {
    font-size: 26px;
    margin-top: 8px;
}
</style>
