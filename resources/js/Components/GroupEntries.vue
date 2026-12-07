<script setup>
import { computed, ref, watch } from "vue";
import { Plus, Pencil, Trash2, Search, Users, Send } from "lucide-vue-next";

import OrderHandle from "./OrderHandle.vue";
const props = defineProps({
    presentationOnly: Boolean,
    entries: Array,
    type: String,
    selected: Number,
    busy: Boolean,
    saveEntry: Function,
    removeEntry: Function,
    memory: { type: Object, default: () => ({}) },
    isLive: Function,
});
const emit = defineEmits(["select", "dirty", "send", "reorder"]);
const dragged = ref(null);
const managing = ref(false);
const query = ref(props.memory.query || "");
const restoredIndex = props.entries.findIndex(
    (entry) => entry.id === props.memory.editingId,
);
const editing = ref(restoredIndex < 0 ? null : restoredIndex);
const formOpen = ref(!props.presentationOnly && (props.memory.formOpen ?? !props.entries.length));
const isExcerpt = computed(() => props.type === "excerpt");
const noun = computed(() => (isExcerpt.value ? "excerpt" : "name"));
const primary = computed(() => (isExcerpt.value ? "body" : "name"));
const secondary = computed(() => (isExcerpt.value ? "reference" : "subtitle"));
const name = ref(props.memory.name || "");
const subtitle = ref(props.memory.subtitle || "");
const baseline = ref(props.memory.baseline || JSON.stringify(["", ""]));
const changed = computed(
    () =>
        formOpen.value &&
        JSON.stringify([name.value, subtitle.value]) !== baseline.value,
);
watch(changed, (value) => emit("dirty", value), { immediate: true });
watch(
    [query, editing, formOpen, name, subtitle, baseline],
    () =>
        Object.assign(props.memory, {
            query: query.value,
            editingId:
                editing.value === null
                    ? null
                    : props.entries[editing.value]?.id,
            formOpen: formOpen.value,
            name: name.value,
            subtitle: subtitle.value,
            baseline: baseline.value,
        }),
    { flush: "sync" },
);
function drop(to) {
    if (dragged.value !== null && !props.busy && !changed.value)
        emit("reorder", dragged.value, to);
    dragged.value = null;
}

const filtered = computed(() =>
    props.entries
        .map((entry, index) => ({
            name: entry[primary.value],
            subtitle: entry[secondary.value],
            index,
            id: entry.id,
        }))
        .filter((person) =>
            `${person.name} ${person.subtitle || ""}`
                .toLowerCase()
                .includes(query.value.toLowerCase()),
        ),
);
function open(index = null) {
    if (changed.value && !confirm(`Discard the ${noun.value} you are editing?`))
        return;
    editing.value = index;
    name.value = index === null ? "" : props.entries[index][primary.value];
    subtitle.value =
        index === null ? "" : props.entries[index][secondary.value] || "";
    baseline.value = JSON.stringify([name.value, subtitle.value]);
    formOpen.value = true;
}
function cancel() {
    if (changed.value && !confirm(`Discard the ${noun.value} you are editing?`))
        return;
    formOpen.value = false;
}
async function submit() {
    if (
        await props.saveEntry(editing.value, {
            [primary.value]: name.value.trim(),
            [secondary.value]: subtitle.value.trim(),
        })
    ) {
        formOpen.value = false;
        name.value = "";
        subtitle.value = "";
        baseline.value = JSON.stringify(["", ""]);
    }
}
async function remove(index) {
    if (
        !confirm(
            `Remove this ${noun.value} from the group? Live will stay unchanged.`,
        )
    )
        return;
    if (changed.value && !confirm(`Discard the ${noun.value} you are editing?`))
        return;
    if (await props.removeEntry(index)) formOpen.value = false;
}
</script>

<template>
    <div class="people-panel">
        <div class="field-row">
            <h3>
                {{ isExcerpt ? "Excerpts" : "Names" }}
                <span class="people-count">{{ entries.length }}</span>
            </h3>
            <button
                v-if="!presentationOnly && entries.length"
                class="text-button"
                :aria-pressed="managing"
                @click="managing = !managing"
            >
                {{ managing ? "Done" : "Organise" }}
            </button>
            <button
                v-if="!presentationOnly"
                class="text-button"
                :disabled="busy || entries.length >= 100"
                @click="open()"
            >
                <Plus :size="14" /> Add {{ noun }}
            </button>
        </div>
        <p class="field-help">
            Click {{ isExcerpt ? "an excerpt" : "a name" }} to preview it, then
            send it to Live.
        </p>
        <div v-if="entries.length > 4" class="search-box people-search">
            <Search :size="15" /><input
                v-model="query"
                :aria-label="isExcerpt ? 'Search excerpts' : 'Search names'"
                :placeholder="
                    isExcerpt
                        ? 'Find text or a reference…'
                        : 'Find a name or title…'
                "
            />
        </div>
        <div
            class="people-list"
            :aria-label="
                isExcerpt ? 'Excerpts in this group' : 'Names in this group'
            "
        >
            <div
                v-for="person in filtered"
                :key="person.id || person.index"
                @dragover.prevent
                @drop.prevent="drop(person.index)"
                class="person-row"
                :class="{
                    selected: selected === person.index,
                    'excerpt-row': isExcerpt,
                }"
            >
                <OrderHandle
                    v-if="managing"
                    :index="person.index"
                    :count="entries.length"
                    :label="person.name"
                    :disabled="busy || changed || !!query"
                    @drag="dragged = $event"
                    @end="dragged = null"
                    @move="emit('reorder', person.index, $event)"
                />
                <button
                    class="person-select"
                    :disabled="busy"
                    :aria-pressed="selected === person.index"
                    :aria-label="`Preview ${person.name}`"
                    @click="emit('select', person.index)"
                >
                    <span class="person-initial">{{
                        isExcerpt
                            ? person.index + 1
                            : person.name.slice(0, 1).toUpperCase()
                    }}</span>
                    <span class="person-description"
                        ><strong>{{ person.name }}</strong
                        ><small v-if="person.subtitle">{{
                            person.subtitle
                        }}</small></span
                    >
                    <span
                        v-if="isLive?.(person.index)"
                        class="row-live"
                        role="img"
                        aria-label="Live"
                        title="Live"
                    ></span>
                </button>
                <div class="person-actions">
                    <button
                        class="icon-button send-row"
                        :disabled="busy"
                        :aria-label="`Send ${person.name} to Live`"
                        title="Send to Live"
                        @click="emit('send', person.index)"
                    >
                        <Send :size="14" />
                    </button>
                    <button
                        v-if="!presentationOnly"
                        class="icon-button"
                        :disabled="busy"
                        :aria-label="`Edit ${person.name}`"
                        @click="open(person.index)"
                    >
                        <Pencil :size="14" />
                    </button>
                    <button
                        v-if="managing"
                        class="icon-button danger"
                        :disabled="busy"
                        :aria-label="`Remove ${person.name}`"
                        @click="remove(person.index)"
                    >
                        <Trash2 :size="14" />
                    </button>
                </div>
            </div>
            <p v-if="entries.length && !filtered.length" class="field-help">
                No {{ isExcerpt ? "excerpts" : "names" }} match your search.
            </p>
        </div>
        <div v-if="!entries.length && !formOpen" class="people-empty">
            <Users :size="24" />
            <p>Add the first {{ noun }} to this group.</p>
        </div>
        <form v-if="formOpen" class="person-form" @submit.prevent="submit">
            <h3>
                {{
                    editing === null
                        ? `Add ${isExcerpt ? "an excerpt" : "a name"}`
                        : `Edit ${noun}`
                }}
            </h3>
            <label v-if="isExcerpt"
                >Excerpt<textarea
                    aria-label="Excerpt"
                    v-model="name"
                    required
                    maxlength="1200"
                    rows="6"
                    :disabled="busy"
                    placeholder="Type a scripture, quotation or key thought…"
                ></textarea
                ><small
                    >{{ name.length }} / 1200 · text fits automatically</small
                ></label
            >
            <label v-else
                >Speaker name<input
                    v-model="name"
                    required
                    maxlength="90"
                    placeholder="e.g. Brendy Mba"
                    :disabled="busy"
            /></label>
            <label
                >{{
                    isExcerpt
                        ? "Reference or attribution"
                        : "Title or organisation"
                }}<input
                    v-model="subtitle"
                    maxlength="150"
                    :placeholder="
                        isExcerpt
                            ? 'e.g. Brendy Mba or Psalm 100:2 (optional)'
                            : 'e.g. Senior Elder (optional)'
                    "
                    :disabled="busy"
            /></label>
            <div class="person-form-actions">
                <button
                    type="submit"
                    class="primary"
                    :disabled="busy || !name.trim()"
                >
                    <Plus v-if="editing === null" :size="15" />{{
                        editing === null ? "Add to list" : `Save ${noun}`
                    }}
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
            <p class="field-help">
                Saved with this group’s design. Live stays unchanged.
            </p>
        </form>
    </div>
</template>
