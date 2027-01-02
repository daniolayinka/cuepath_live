<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from "vue";
import { ChevronDown } from "lucide-vue-next";
const props = defineProps({
    options: Array,
    editable: Boolean,
    menuTarget: { type: String, default: "body" },
    filterOptions: { type: Boolean, default: true },
    search: { type: String, default: "" },
    id: String,
    label: String,
    ariaLabel: String,
    placeholder: String,
    resultsLabel: String,
    modelValue: String,
    disabled: Boolean,
});
const emit = defineEmits(["update:modelValue", "update:search"]);
const root = ref(null),
    searchInput = ref(null),
    results = ref(null),
    open = ref(false),
    position = ref({}),
    query = ref(props.search || ""),
    active = ref(0);
const selectedTitle = computed(
    () =>
        props.options.find((book) => book.id === props.modelValue)?.name || "",
);
const searchText = (value) =>
    value.normalize("NFD").replace(/\p{M}/gu, "").toLowerCase().trim();
const filtered = computed(() =>
    !props.filterOptions
        ? props.options
        : props.options.filter((book) =>
              searchText(book.name).includes(searchText(query.value)),
          ),
);
watch(
    () => props.search,
    (value) => {
        if (value !== query.value) query.value = value || "";
    },
);
watch(query, () => {
    emit("update:search", query.value);
    active.value = 0;
    if (results.value) results.value.scrollTop = 0;
    if (open.value) nextTick(placeResults);
});
watch(
    () => props.options,
    () => {
        active.value = 0;
    },
);
watch(
    () => props.disabled,
    (value) => {
        if (value) open.value = false;
    },
);
function placeResults() {
    if (!open.value) return;
    const bounds = searchInput.value?.getBoundingClientRect();
    if (!bounds) return;
    if (bounds.bottom < 0 || bounds.top > window.innerHeight) {
        open.value = false;
        return;
    }
    const below = window.innerHeight - bounds.bottom - 8;
    const above = bounds.top - 8;
    const openAbove = below < 220 && above > below;
    const desiredHeight = props.filterOptions
        ? 220
        : Math.max(46, filtered.value.length * 42 + 12);
    const height = Math.min(
        desiredHeight,
        Math.max(40, openAbove ? above : below),
    );
    const width = Math.min(
        props.editable ? bounds.width : Math.max(bounds.width, 250),
        window.innerWidth - 16,
    );
    position.value = {
        left: `${Math.max(8, Math.min(bounds.left, window.innerWidth - width - 8))}px`,
        top: `${openAbove ? bounds.top - height - 5 : bounds.bottom + 5}px`,
        width: `${width}px`,
        height: `${height}px`,
    };
}
watch(
    open,
    (value) => {
        if (value) placeResults();
    },
    { flush: "post" },
);
async function expand() {
    if (props.disabled || open.value) return;
    if (!props.editable) query.value = "";
    active.value = 0;
    open.value = true;
    placeResults();
    await nextTick();
    if (!props.editable) searchInput.value?.select();
}
function select(book) {
    if (props.disabled) return;
    emit("update:modelValue", book.id);
    open.value = false;
}
async function onKeydown(event) {
    if (props.disabled) return;
    if (event.key === "Escape" || event.key === "Tab") {
        open.value = false;
        return;
    }
    if (event.key === "Enter") {
        event.preventDefault();
        if (open.value && filtered.value[active.value])
            select(filtered.value[active.value]);
        else expand();
    }
    if (event.key === "ArrowDown" || event.key === "ArrowUp") {
        event.preventDefault();
        if (!open.value) expand();
        else
            active.value = Math.max(
                0,
                Math.min(
                    filtered.value.length - 1,
                    active.value + (event.key === "ArrowDown" ? 1 : -1),
                ),
            );
        await nextTick();
        results.value
            ?.querySelectorAll('[role="option"]')
            [active.value]?.scrollIntoView({ block: "nearest" });
    }
}
function outside(event) {
    if (
        !root.value?.contains(event.target) &&
        !results.value?.contains(event.target)
    )
        open.value = false;
}
onMounted(() => {
    document.addEventListener("pointerdown", outside);
    document.addEventListener("scroll", placeResults, true);
    window.addEventListener("resize", placeResults);
});
onUnmounted(() => {
    document.removeEventListener("pointerdown", outside);
    document.removeEventListener("scroll", placeResults, true);
    window.removeEventListener("resize", placeResults);
});
</script>
<template>
    <div ref="root" class="search-picker">
        <label :for="`${id}-search`">{{ label }}</label>
        <div class="search-input">
            <input
                ref="searchInput"
                :id="`${id}-search`"
                role="combobox"
                :aria-label="ariaLabel"
                aria-autocomplete="list"
                :aria-controls="`${id}-options`"
                :aria-expanded="open"
                :aria-activedescendant="
                    open && filtered[active]
                        ? `${id}-${filtered[active].id}`
                        : undefined
                "
                :value="editable ? query : open ? query : selectedTitle"
                :placeholder="
                    open && !editable
                        ? placeholder
                        : selectedTitle || placeholder
                "
                :disabled="disabled"
                autocomplete="off"
                @focus="expand"
                @click="expand"
                @input="
                    query = $event.target.value;
                    open = true;
                "
                @keydown="onKeydown"
                @blur="open = false"
            />
            <ChevronDown :size="14" aria-hidden="true" />
        </div>
        <Teleport :to="menuTarget">
            <div
                v-if="open"
                :id="`${id}-options`"
                ref="results"
                class="search-results"
                :style="position"
                role="listbox"
                :aria-label="resultsLabel"
            >
                <button
                    v-for="(book, index) in filtered"
                    :id="`${id}-${book.id}`"
                    :key="book.id"
                    type="button"
                    role="option"
                    :aria-selected="modelValue === book.id"
                    :class="{ active: active === index }"
                    tabindex="-1"
                    @mousedown.prevent
                    @click="select(book)"
                    @pointermove="active = index"
                >
                    {{ book.name }}
                </button>
                <p v-if="!filtered.length" role="status">
                    No matching results.
                </p>
            </div>
        </Teleport>
    </div>
</template>
<style scoped>
.search-picker {
    position: relative;
    min-width: 0;
}
.search-picker > label {
    display: block;
    font-size: 11px;
    font-weight: 600;
    color: #4f5b5b;
}
.search-input {
    position: relative;
    margin-top: 7px;
}
.search-input input {
    display: block;
    width: 100%;
    padding: 10px 30px 10px 11px;
    border: 1px solid #e0e2da;
    border-radius: 5px;
    background: #fff;
    color: #253143;
    font-size: 12px;
    line-height: 1.45;
}
.search-input svg {
    position: absolute;
    right: 10px;
    top: 50%;
    transform: translateY(-50%);
    pointer-events: none;
    color: #798170;
}
.search-results {
    position: fixed;
    z-index: 150;
    height: 220px;
    overflow-y: auto;
    padding: 5px;
    background: white;
    border: 1px solid #d9ddd1;
    border-radius: 6px;
    box-shadow: 0 8px 24px #17223920;
}
.search-results button {
    display: block;
    width: 100%;
    text-align: left;
    padding: 9px 10px;
    font-size: 12px;
    border-radius: 4px;
    color: #253143;
}
.search-results button.active {
    background: #eef1e7;
}
.search-results button[aria-selected="true"] {
    font-weight: 700;
}
.search-results p {
    padding: 10px;
    color: #798170;
    font-size: 12px;
}
</style>
