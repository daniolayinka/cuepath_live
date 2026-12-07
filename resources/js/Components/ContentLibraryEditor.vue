<script setup>
import { computed, nextTick, ref } from "vue";
import { Plus, Save, Trash2, ChevronUp, ChevronDown } from "lucide-vue-next";
import { api } from "../lib/api";
import { blankItem } from "../lib/graphics";
import { tickerDefaults } from "../lib/ticker";
const props = defineProps({
    kind: String,
    memory: Object,
    session: Object,
    branding: Object,
    commit: Function,
    remove: Function,
});
const emit = defineEmits(["cancel"]);
const editorRoot = ref(null);
const clone = (value) => JSON.parse(JSON.stringify(value));
const draft = computed({
    get: () => props.memory.draft,
    set: (value) => (props.memory.draft = value),
});
const ticker = computed(() => props.kind === "ticker");
const excerpt = computed(() => props.kind === "excerpt");
const field = computed(() =>
    ticker.value ? "messages" : excerpt.value ? "excerpts" : "people",
);
const primary = computed(() =>
    props.kind === "lower_third" ? "name" : "body",
);
const secondary = computed(() => (excerpt.value ? "reference" : "subtitle"));
const noun = computed(() =>
    ticker.value ? "message" : excerpt.value ? "excerpt" : "name",
);
const content = (value) =>
    value
        ? JSON.stringify([
              value.title || value.name || "",
              (value[field.value] || []).map((entry) => [
                  entry.id,
                  entry[primary.value] || "",
                  ticker.value ? "" : entry[secondary.value] || "",
              ]),
          ])
        : "";
const dirty = computed(
    () => content(draft.value) !== (props.memory.baseline || ""),
);
const valid = computed(
    () =>
        draft.value &&
        (draft.value.title || draft.value.name || "").trim() &&
        draft.value[field.value].length &&
        draft.value[field.value].every((entry) => entry[primary.value].trim()),
);
function open(item = null) {
    if (props.session.saving) return false;
    if (
        dirty.value &&
        draft.value &&
        draft.value.id !== item?.id &&
        !confirm("Discard this unsaved group draft?")
    )
        return false;
    if (item?.id && draft.value?.id === item.id && dirty.value) return true;
    draft.value = item
        ? clone(item)
        : ticker.value
          ? { id: null, name: "", messages: [], config: { ...tickerDefaults } }
          : blankItem(props.kind, props.branding);
    if (!item && props.kind === "lower_third" && !draft.value.config.logo_id)
        draft.value.config.template = "plain";
    draft.value[field.value] ||= [];
    if (
        item &&
        !ticker.value &&
        !draft.value[field.value].length &&
        draft.value.config[primary.value]
    ) {
        draft.value[field.value].push({
            id: crypto.randomUUID(),
            [primary.value]: draft.value.config[primary.value],
            [secondary.value]: draft.value.config[secondary.value] || "",
        });
    }
    props.memory.baseline = content(draft.value);
    props.memory.error = "";
    props.memory.notice = "";
    nextTick(() => editorRoot.value?.querySelector("input")?.focus());
    return true;
}
function add() {
    draft.value[field.value].push({
        id: crypto.randomUUID(),
        [primary.value]: "",
        ...(!ticker.value ? { [secondary.value]: "" } : {}),
    });
}
function move(index, delta) {
    const rows = draft.value[field.value];
    const [entry] = rows.splice(index, 1);
    rows.splice(index + delta, 0, entry);
}
async function save() {
    if (!valid.value || props.session.saving) return;
    props.session.saving = true;
    props.memory.error = "";
    const memory = props.memory,
        session = props.session,
        commit = props.commit;
    const body = clone(draft.value);
    try {
        const base = ticker.value ? "/studio/ticker/groups" : "/studio/items";
        const result = await api(
            body.id
                ? `${base}/${body.id}/${ticker.value ? "content" : "group-content"}`
                : base,
            body.id ? "PATCH" : "POST",
            body,
        );
        // Keep the editor independent of the currently selected presentation.
        memory.draft = clone(result);
        memory.baseline = content(result);
        memory.notice = "Group saved.";
        commit?.(result);
    } catch (error) {
        memory.error = error.message;
    } finally {
        session.saving = false;
    }
}
async function removeSaved() {
    if (
        !draft.value?.id ||
        props.session.saving ||
        !confirm("Delete this saved group? Its Live copy will stay unchanged.")
    )
        return;
    const memory = props.memory,
        session = props.session,
        removed = props.remove,
        id = draft.value.id;
    session.saving = true;
    try {
        await api(
            `${ticker.value ? "/studio/ticker/groups" : "/studio/items"}/${id}`,
            "DELETE",
        );
        memory.draft = null;
        memory.baseline = "";
        removed?.(id);
    } catch (error) {
        memory.error = error.message;
    } finally {
        session.saving = false;
    }
}
function cancel() {
    if (dirty.value && !confirm("Discard this unsaved group draft?")) return;
    props.memory.draft = null;
    props.memory.baseline = "";
    emit("cancel");
}
defineExpose({ open, dirty });
</script>
<template>
    <section
        ref="editorRoot"
        class="content-library-editor song-library-editor"
        aria-label="Group editor"
    >
        <form
            v-if="draft"
            class="group-content-form song-library-form"
            @submit.prevent="save"
        >
            <fieldset class="song-editor-fields" :disabled="session.saving">
                <label
                    >Group name<input
                        v-if="ticker"
                        v-model="draft.name"
                        required
                        maxlength="160" /><input
                        v-else
                        v-model="draft.title"
                        required
                        maxlength="160"
                /></label>
                <p v-if="memory.error" role="alert" class="song-editor-error">
                    {{ memory.error }}
                </p>
                <article
                    v-for="(entry, index) in draft[field]"
                    :key="entry.id"
                    class="content-entry-editor"
                >
                    <div class="field-row">
                        <strong>{{ noun }} {{ index + 1 }}</strong>
                        <div class="content-entry-actions">
                            <button
                                type="button"
                                :aria-label="`Move ${noun} ${index + 1} up`"
                                :disabled="!index"
                                @click="move(index, -1)"
                            >
                                <ChevronUp :size="15" />
                            </button>
                            <button
                                type="button"
                                :aria-label="`Move ${noun} ${index + 1} down`"
                                :disabled="index === draft[field].length - 1"
                                @click="move(index, 1)"
                            >
                                <ChevronDown :size="15" />
                            </button>
                            <button
                                type="button"
                                :aria-label="`Remove ${noun} ${index + 1}`"
                                @click="draft[field].splice(index, 1)"
                            >
                                <Trash2 :size="15" />
                            </button>
                        </div>
                    </div>
                    <label v-if="kind === 'lower_third'"
                        >Speaker name<input
                            v-model="entry.name"
                            :aria-label="`Speaker name ${index + 1}`"
                            required
                            maxlength="90"
                    /></label>
                    <label v-else
                        >{{ ticker ? "Message" : "Excerpt"
                        }}<textarea
                            v-model="entry.body"
                            :aria-label="`${ticker ? 'Message' : 'Excerpt'} ${index + 1}`"
                            required
                            :maxlength="ticker ? 1000 : 1200"
                            rows="4"
                        ></textarea>
                    </label>
                    <label v-if="!ticker"
                        >{{
                            excerpt
                                ? "Reference or attribution"
                                : "Title or organisation"
                        }}<input
                            v-model="entry[secondary]"
                            :aria-label="`${excerpt ? 'Reference' : 'Title'} ${index + 1}`"
                            maxlength="150"
                    /></label>
                </article>
                <button
                    type="button"
                    class="secondary"
                    :disabled="draft[field].length >= (ticker ? 50 : 100)"
                    @click="add"
                >
                    <Plus :size="15" />Add {{ noun }}
                </button>
            </fieldset>
            <footer class="song-editor-footer song-library-editor-footer">
                <span v-if="memory.notice && !dirty" role="status">{{
                    memory.notice
                }}</span>
                <button
                    class="primary"
                    type="submit"
                    :disabled="session.saving || !dirty || !valid"
                >
                    <Save :size="15" />{{
                        session.saving ? "Saving…" : "Save group"
                    }}
                </button>
                <button
                    v-if="draft.id"
                    class="icon-button danger"
                    type="button"
                    aria-label="Delete group"
                    :disabled="session.saving"
                    @click="removeSaved"
                >
                    <Trash2 :size="16" />
                </button>
                <button
                    class="text-button"
                    type="button"
                    :disabled="session.saving"
                    @click="cancel"
                >
                    Cancel
                </button>
            </footer>
        </form>
        <p v-else class="song-editor-empty">
            Use a group’s pencil to edit it, or create a group.
        </p>
    </section>
</template>
