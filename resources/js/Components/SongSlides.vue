<script setup>
import { computed, ref, watch } from "vue";
import { Pencil, Send, Music2 } from "lucide-vue-next";
import OrderHandle from "./OrderHandle.vue";
import { songLyrics, songSlides, splitLyrics } from "../lib/graphics";

const props = defineProps({
    item: Object,
    selected: Number,
    busy: Boolean,
    saveLyrics: Function,
    memory: { type: Object, default: () => ({}) },
    isLive: Function,
});
const emit = defineEmits(["select", "dirty", "send", "reorder"]);
const dragged = ref(null);
function drop(to) {
    if (dragged.value !== null && to > 0 && !props.busy && !dirty.value)
        emit("reorder", dragged.value, to);
    dragged.value = null;
}
const editing = ref(props.memory.editing ?? !songLyrics(props.item).trim());
const lyrics = ref(props.memory.lyrics ?? songLyrics(props.item));
const artist = ref(props.memory.artist ?? props.item.artist ?? "");
const baseline = ref(
    props.memory.baseline || JSON.stringify([lyrics.value, artist.value]),
);
const dirty = computed(
    () =>
        editing.value &&
        JSON.stringify([lyrics.value, artist.value]) !== baseline.value,
);
watch(dirty, (value) => emit("dirty", value), { immediate: true });
watch(
    [editing, lyrics, artist, baseline],
    () =>
        Object.assign(props.memory, {
            editing: editing.value,
            lyrics: lyrics.value,
            artist: artist.value,
            baseline: baseline.value,
        }),
    { flush: "sync" },
);
const slides = computed(() => songSlides(props.item));
const draftCount = computed(() => splitLyrics(lyrics.value).length);
function open() {
    lyrics.value = songLyrics(props.item);
    artist.value = props.item.artist || "";
    baseline.value = JSON.stringify([lyrics.value, artist.value]);
    editing.value = true;
}
function cancel() {
    if (dirty.value && !confirm("Discard the lyrics you are editing?")) return;
    editing.value = false;
}
async function save() {
    if (await props.saveLyrics(lyrics.value, artist.value.trim())) {
        editing.value = false;
        baseline.value = JSON.stringify([lyrics.value, artist.value]);
    }
}
</script>

<template>
    <div class="song-slides">
        <div class="field-row">
            <h3>
                Slides <span class="people-count">{{ slides.length }}</span>
            </h3>
            <button class="text-button" :disabled="busy" @click="open">
                <Pencil :size="14" /> Edit lyrics
            </button>
        </div>
        <p class="field-help">
            Click a slide to preview it, then send it to Live.
        </p>
        <div class="people-list" aria-label="Song slides">
            <div
                v-for="(slide, index) in slides"
                :key="slide.id || index"
                class="person-row song-slide"
                :class="{ selected: selected === index }"
                @dragover.prevent
                @drop.prevent="drop(index)"
            >
                <OrderHandle
                    v-if="index > 0"
                    :index="index - 1"
                    :count="slides.length - 1"
                    :label="`lyrics ${index}`"
                    :disabled="busy || dirty"
                    @drag="dragged = $event + 1"
                    @end="dragged = null"
                    @move="emit('reorder', index, $event + 1)"
                />
                <button
                    class="person-select"
                    :disabled="busy"
                    :aria-pressed="selected === index"
                    :aria-label="
                        index === 0
                            ? 'Preview title slide'
                            : `Preview lyrics ${index}`
                    "
                    @click="emit('select', index)"
                >
                    <span class="person-initial"
                        ><Music2 v-if="index === 0" :size="14" /><template
                            v-else
                            >{{ index }}</template
                        ></span
                    >
                    <span class="person-description"
                        ><small class="slide-label">{{ slide.label }}</small
                        ><strong>{{ slide.text }}</strong
                        ><small v-if="slide.reference">{{
                            slide.reference
                        }}</small></span
                    >
                    <span
                        v-if="isLive?.(index)"
                        class="row-live"
                        role="img"
                        aria-label="Live"
                        title="Live"
                    ></span>
                </button>
                <button
                    class="icon-button send-row"
                    :disabled="busy"
                    :aria-label="
                        index === 0
                            ? 'Send title slide to Live'
                            : `Send lyrics ${index} to Live`
                    "
                    title="Send to Live"
                    @click="emit('send', index)"
                >
                    <Send :size="14" />
                </button>
            </div>
        </div>
        <form v-if="editing" class="person-form" @submit.prevent="save">
            <h3>Edit song</h3>
            <label
                >Author or artist<input
                    v-model="artist"
                    maxlength="150"
                    :disabled="busy"
                    placeholder="Shown on the title slide only (optional)"
            /></label>
            <label
                >Lyrics<textarea
                    v-model="lyrics"
                    aria-label="Lyrics"
                    rows="12"
                    maxlength="120200"
                    :disabled="busy"
                    placeholder="First line of the first verse&#10;Second line&#10;&#10;First line of the next verse&#10;Second line"
                ></textarea>
            </label>
            <p class="field-help">
                Enter twice to start a new slide. Enter once for a new line
                within a slide.
            </p>
            <p class="field-help">
                {{ draftCount }} lyric
                {{ draftCount === 1 ? "slide" : "slides" }} + title slide. The
                title and artist appear only on the first slide.
            </p>
            <div class="person-form-actions">
                <button type="submit" class="primary" :disabled="busy">
                    Save lyrics
                </button>
                <button
                    type="button"
                    class="text-button"
                    :disabled="busy"
                    @click="cancel"
                >
                    Cancel
                </button>
            </div>
        </form>
    </div>
</template>
