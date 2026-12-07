<script setup>
import { computed, nextTick, ref, watch } from "vue";
import { Save } from "lucide-vue-next";
import { api } from "../lib/api";
import { blankItem, songLyrics } from "../lib/graphics";
const props = defineProps({
    memory: Object,
    branding: Object,
    session: Object,
    commit: Function,
});
const emit = defineEmits(["cancel"]);
const draft = computed({
    get: () => props.memory.draft || null,
    set: (value) => {
        props.memory.draft = value;
    },
});
const baseline = computed({
    get: () => props.memory.baseline || "",
    set: (value) => {
        props.memory.baseline = value;
    },
});
const working = computed({
    get: () => props.session.saving,
    set: (value) => {
        props.session.saving = value;
    },
});
const error = computed({
    get: () => props.memory.error || "",
    set: (value) => {
        props.memory.error = value;
    },
});
const notice = computed({
    get: () => props.memory.notice || "",
    set: (value) => {
        props.memory.notice = value;
    },
});
const titleInput = ref(null),
    lyricsInput = ref(null);
const serialise = (value) =>
    value ? JSON.stringify([value.title, value.artist, value.lyrics]) : "";
const dirty = computed(() => serialise(draft.value) !== baseline.value);
const valid = computed(
    () => draft.value?.title.trim() && draft.value?.lyrics.trim(),
);
watch(
    dirty,
    (value) => {
        props.memory.dirty = value;
        if (value) notice.value = "";
    },
    { immediate: true, flush: "sync" },
);
function open(item = null) {
    if (working.value) return false;
    if (draft.value && item?.id === draft.value.id && dirty.value) return true;
    if (dirty.value && !confirm("Discard the song draft in Editor?"))
        return false;
    draft.value = {
        id: item?.id || null,
        title: item?.title || "",
        artist: item?.artist || "",
        lyrics: item ? songLyrics(item) : "",
        updated_at: item?.updated_at || null,
    };
    baseline.value = serialise(draft.value);
    error.value = notice.value = "";
    nextTick(() => {
        const input = item ? lyricsInput.value : titleInput.value;
        input?.focus();
        input?.setSelectionRange(0, 0);
        if (input) input.scrollTop = 0;
    });
    return true;
}
function cancel() {
    if (dirty.value && !confirm("Discard the song draft in Editor?")) return;
    draft.value = null;
    baseline.value = "";
    error.value = notice.value = "";
    emit("cancel");
}
async function save() {
    if (!valid.value || working.value || !dirty.value) return;
    working.value = true;
    error.value = notice.value = "";
    try {
        const fields = {
            title: draft.value.title.trim(),
            artist: draft.value.artist.trim(),
            lyrics: draft.value.lyrics,
        };
        const item = draft.value.id
            ? await api(`/studio/items/${draft.value.id}/content`, "PATCH", {
                  ...fields,
              })
            : await api("/studio/items", "POST", {
                  ...blankItem("song", props.branding),
                  ...fields,
              });
        draft.value = {
            id: item.id,
            title: item.title,
            artist: item.artist || "",
            lyrics: songLyrics(item),
            updated_at: item.updated_at,
        };
        baseline.value = serialise(draft.value);
        props.commit?.(item);
        props.memory.dirty = false;
        notice.value = "Song saved.";
    } catch (e) {
        error.value = e.message;
    } finally {
        working.value = false;
    }
}
defineExpose({ open, dirty });
</script>
<template>
    <section class="song-library-editor" aria-label="Song editor">
        <template v-if="draft">
            <div class="song-editor-caption">
                <strong>{{
                    draft.id ? "Edit song" : "Create song"
                }}</strong><span v-if="dirty" class="unsaved">Unsaved</span>
            </div>
            <div v-if="error" class="song-editor-error" role="alert">
                <span>{{ error }}</span><button
                    type="button"
                    class="text-button"
                    aria-label="Dismiss error"
                    @click="error = ''"
                >
                    Dismiss
                </button>
            </div>
            <form class="song-library-form" @submit.prevent="save">
                <fieldset :disabled="working">
                    <label
                        >Song title<input
                            ref="titleInput"
                            v-model="draft.title"
                            aria-label="Song title"
                            maxlength="160"
                            required
                    /></label>
                    <label
                        >Author or artist
                        <span class="optional-label">(optional)</span
                        ><input v-model="draft.artist" maxlength="150"
                    /></label>
                    <label class="song-library-lyrics"
                        >Lyrics<textarea
                            ref="lyricsInput"
                            v-model="draft.lyrics"
                            aria-label="Lyrics"
                            rows="18"
                            maxlength="120200"
                            required
                            placeholder="First line&#10;Second line&#10;&#10;Next slide"
                        />
                    </label>
                    <p class="field-help">
                        Enter: new line · Blank line: new slide.
                    </p>
                </fieldset>
                <footer class="song-library-editor-footer">
                    <button
                        type="submit"
                        class="secondary"
                        :disabled="working || !valid || !dirty"
                    >
                        <Save :size="15" />{{
                            draft.id ? "Save changes" : "Save song"
                        }}
                    </button>
                    <button
                        type="button"
                        class="text-button"
                        :disabled="working"
                        @click="cancel"
                    >
                        Cancel
                    </button>
                    <span v-if="notice" class="inline-status" role="status">{{
                        notice
                    }}</span>
                </footer>
            </form>
        </template>
        <div v-else class="song-editor-empty">
            <p>Use a song’s pencil to edit its lyrics, or create a new song.</p>
        </div>
    </section>
</template>
