<script setup>
import { onMounted, ref, watch } from "vue";
const props = defineProps({
    modelValue: { type: String, default: "" },
    label: String,
});
const emit = defineEmits(["update:modelValue"]);
const editor = ref(null),
    linkOpen = ref(false),
    linkUrl = ref(""),
    linkError = ref("");
let savedRange = null,
    history = [],
    historyIndex = -1;
function remember() {
    const selection = window.getSelection();
    if (
        selection?.rangeCount &&
        editor.value?.contains(selection.getRangeAt(0).commonAncestorContainer)
    )
        savedRange = selection.getRangeAt(0).cloneRange();
}
function record() {
    const value = editor.value.innerHTML;
    if (history[historyIndex] !== value) {
        history = history.slice(0, historyIndex + 1);
        history.push(value);
        if (history.length > 100) history.shift();
        historyIndex = history.length - 1;
    }
    emit("update:modelValue", value);
    remember();
}
function range() {
    editor.value.focus();
    const selection = window.getSelection();
    if (
        savedRange &&
        editor.value.contains(savedRange.commonAncestorContainer)
    ) {
        selection.removeAllRanges();
        selection.addRange(savedRange);
    }
    if (
        !selection.rangeCount ||
        !editor.value.contains(selection.getRangeAt(0).commonAncestorContainer)
    ) {
        const value = document.createRange();
        value.selectNodeContents(editor.value);
        value.collapse(false);
        selection.removeAllRanges();
        selection.addRange(value);
    }
    return selection.getRangeAt(0);
}
function placeAfter(node) {
    const value = document.createRange();
    value.setStartAfter(node);
    value.collapse(true);
    const selection = window.getSelection();
    selection.removeAllRanges();
    selection.addRange(value);
    savedRange = value.cloneRange();
}
function format(tag) {
    const selected = range();
    if (selected.collapsed) return;
    const wrapper = document.createElement(tag);
    wrapper.appendChild(selected.extractContents());
    selected.insertNode(wrapper);
    const selection = window.getSelection();
    selected.selectNodeContents(wrapper);
    selection.removeAllRanges();
    selection.addRange(selected);
    record();
}
function clearFormatting() {
    const selected = range();
    if (selected.collapsed) return;
    const text = document.createTextNode(selected.toString());
    selected.deleteContents();
    selected.insertNode(text);
    placeAfter(text);
    record();
}
function insertText(text) {
    const selected = range();
    selected.deleteContents();
    const fragment = document.createDocumentFragment();
    const lines = text.split(/\r?\n/);
    lines.forEach((line, index) => {
        if (index) fragment.appendChild(document.createElement("br"));
        fragment.appendChild(document.createTextNode(line));
    });
    const last = fragment.lastChild;
    selected.insertNode(fragment);
    if (last) placeAfter(last);
    record();
}
function addLink() {
    if (!/^(https?:\/\/|mailto:|\/(?!\/)|#)/i.test(linkUrl.value.trim())) {
        linkError.value = "Use an https:// URL, email link or site path.";
        return;
    }
    const selected = range();
    const link = document.createElement("a");
    link.href = linkUrl.value.trim();
    link.rel = "noopener noreferrer";
    link.appendChild(
        selected.collapsed
            ? document.createTextNode(linkUrl.value.trim())
            : selected.extractContents(),
    );
    selected.insertNode(link);
    placeAfter(link);
    record();
    linkOpen.value = false;
    linkUrl.value = "";
    linkError.value = "";
}
function undo(step) {
    const index = historyIndex + step;
    if (index < 0 || index >= history.length) return;
    historyIndex = index;
    editor.value.innerHTML = history[index];
    savedRange = null;
    emit("update:modelValue", history[index]);
}
function keydown(event) {
    if (event.ctrlKey || event.metaKey) {
        const key = event.key.toLowerCase();
        if (["b", "i", "u"].includes(key)) {
            event.preventDefault();
            format({ b: "strong", i: "em", u: "u" }[key]);
        }
        if (key === "z" || key === "y") {
            event.preventDefault();
            undo(key === "y" || event.shiftKey ? 1 : -1);
        }
    } else if (event.key === "Enter") {
        event.preventDefault();
        insertText("\n");
    }
}
onMounted(() => {
    editor.value.innerHTML = props.modelValue;
    history = [props.modelValue];
    historyIndex = 0;
});
watch(
    () => props.modelValue,
    (value) => {
        if (editor.value && editor.value.innerHTML !== value) {
            editor.value.innerHTML = value;
            history = [value];
            historyIndex = 0;
            savedRange = null;
        }
    },
);
</script>
<template>
    <div class="rich-input">
        <div class="rich-toolbar" role="toolbar" aria-label="Text formatting">
            <button
                type="button"
                aria-label="Bold"
                title="Bold (Ctrl/Cmd+B)"
                @mousedown.prevent
                @click="format('strong')"
            >
                <strong>B</strong></button
            ><button
                type="button"
                aria-label="Italic"
                @mousedown.prevent
                @click="format('em')"
            >
                <em>I</em></button
            ><button
                type="button"
                aria-label="Underline"
                @mousedown.prevent
                @click="format('u')"
            >
                <u>U</u></button
            ><button
                type="button"
                aria-label="Inline code"
                @mousedown.prevent
                @click="format('code')"
            >
                &lt;/&gt;</button
            ><button
                type="button"
                @mousedown.prevent
                @click="linkOpen = !linkOpen"
            >
                Link</button
            ><button type="button" @mousedown.prevent @click="clearFormatting">
                Clear format</button
            ><button
                type="button"
                aria-label="Undo text edit"
                @mousedown.prevent
                @click="undo(-1)"
            >
                ↶</button
            ><button
                type="button"
                aria-label="Redo text edit"
                @mousedown.prevent
                @click="undo(1)"
            >
                ↷
            </button>
        </div>
        <div v-if="linkOpen" class="link-editor">
            <label
                >Link URL<input
                    v-model="linkUrl"
                    type="text"
                    placeholder="https://example.com"
                    @keydown.enter.prevent="addLink" /></label
            ><button type="button" @click="addLink">Insert link</button>
            <p v-if="linkError" role="alert">{{ linkError }}</p>
        </div>
        <div
            ref="editor"
            class="rich-editable"
            contenteditable="true"
            role="textbox"
            :aria-label="label"
            aria-multiline="true"
            spellcheck="true"
            @input="record"
            @mouseup="remember"
            @keyup="remember"
            @keydown="keydown"
            @paste.prevent="
                insertText($event.clipboardData.getData('text/plain'))
            "
            @drop.prevent
        ></div>
    </div>
</template>
<style scoped>
.rich-input {
    border: 1px solid var(--line, #dfe3ee);
    border-radius: 10px;
    overflow: hidden;
    background: var(--paper, #fff);
    color: var(--ink, #171d35);
}
.rich-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    padding: 8px;
    border-bottom: 1px solid var(--line, #dfe3ee);
    background: var(--back, #f3f4fa);
}
button {
    padding: 6px 9px;
    border: 1px solid transparent;
    border-radius: 5px;
    font-size: 12px;
    background: transparent;
    color: inherit;
    cursor: pointer;
}
button:hover {
    border-color: var(--line, #dfe3ee);
    background: #8b87ea16;
}
.rich-editable {
    padding: 16px;
    min-height: 110px;
    font-size: 16px;
    line-height: 1.85;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
    outline: none;
}
.rich-editable:focus {
    box-shadow: inset 0 0 0 2px #8b87ea;
}
.rich-editable :deep(a) {
    color: #8583d9;
    text-decoration: underline;
}
.rich-editable :deep(code) {
    background: #8b87ea20;
    padding: 2px 4px;
    border-radius: 3px;
}
.link-editor {
    display: flex;
    gap: 10px;
    padding: 12px;
    flex-wrap: wrap;
    align-items: end;
}
label {
    font-size: 12px;
}
input {
    display: block;
    padding: 8px;
    margin-top: 5px;
    border: 1px solid var(--line);
    border-radius: 5px;
    color: inherit;
    background: var(--paper);
}
button:focus-visible,
input:focus-visible {
    outline: 2px solid #8b87ea;
    outline-offset: 2px;
}
</style>
