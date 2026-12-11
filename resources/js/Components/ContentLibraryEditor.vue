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
const expandedEntries = ref(new Set());
function toggleEntry(id) {
    if (expandedEntries.value.has(id)) expandedEntries.value.delete(id);
    else expandedEntries.value.add(id);
}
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
    expandedEntries.value = new Set(
        draft.value[field.value].slice(0, 1).map((entry) => entry.id),
    );
    props.memory.error = "";
    props.memory.notice = "";
    nextTick(() => editorRoot.value?.querySelector("input")?.focus());
    return true;
}
function add() {
    const id = crypto.randomUUID();
    draft.value[field.value].push({
        id,
        [primary.value]: "",
        ...(!ticker.value ? { [secondary.value]: "" } : {}),
    });
    expandedEntries.value.add(id);
}
function move(index, delta) {
    const rows = draft.value[field.value];
    const [entry] = rows.splice(index, 1);
    rows.splice(index + delta, 0, entry);
}
async function save() {
    if (!dirty.value || !valid.value || props.session.saving) return;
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
                        <button
                            type="button"
                            class="content-entry-toggle"
                            :aria-label="`${expandedEntries.has(entry.id) ? 'Collapse' : 'Expand'} ${noun} ${index + 1}`"
                            :aria-expanded="expandedEntries.has(entry.id)"
                            :aria-controls="`entry-fields-${entry.id}`"
                            @click="toggleEntry(entry.id)"
                        >
                            <component
                                :is="
                                    expandedEntries.has(entry.id)
                                        ? ChevronUp
                                        : ChevronDown
                                "
                                :size="14"
                            />
                            <strong>{{ noun }} {{ index + 1 }}</strong>
                        </button>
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
                    <p
                        v-if="!expandedEntries.has(entry.id)"
                        class="content-entry-preview"
                    >
                        {{ entry[primary] || `Empty ${noun}` }}
                    </p>
                    <div
                        v-show="expandedEntries.has(entry.id)"
                        :id="`entry-fields-${entry.id}`"
                        class="content-entry-fields"
                    >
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
                    </div>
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
                        session.saving
                            ? "Saving…"
                            : draft.id
                              ? "Save changes"
                              : "Save group"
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
                    {{ dirty ? "Cancel" : "Close" }}
                </button>
            </footer>
        </form>
        <p v-else class="song-editor-empty">
            Use a group’s pencil to edit it, or create a group.
        </p>
    </section>
</template>
<style scoped>
.content-entry-toggle {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: transparent;
    border: 0;
    color: inherit;
    padding: 4px 0;
    cursor: pointer;
}
.content-entry-toggle:focus-visible {
    outline: 2px solid var(--ui-focus);
    outline-offset: 3px;
}
.content-entry-preview {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    margin: 4px 0 0;
    font-size: 12px;
    color: var(--ui-muted);
}
.content-entry-fields {
    display: grid;
    gap: 10px;
}
</style>
