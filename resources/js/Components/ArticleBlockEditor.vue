<script setup>
import { computed, onMounted } from "vue";
import RichTextInput from "./RichTextInput.vue";
const props = defineProps({
    modelValue: { type: Array, default: () => [] },
    legacyHtml: String,
    imagePreviews: Object,
    uploading: Boolean,
    embedHosts: Array,
});
const emit = defineEmits(["update:modelValue", "upload"]);
const labels = {
    paragraph: "Paragraph",
    heading: "Heading",
    subheading: "Subheading",
    quote: "Quote",
    bullets: "Bulleted list",
    numbered: "Numbered list",
    image: "Image",
    embed: "Embed code / iframe",
};
const previews = computed(() => props.imagePreviews || {});
function replace(blocks) {
    emit("update:modelValue", blocks);
}
function add(type) {
    replace([
        ...props.modelValue,
        {
            id: crypto.randomUUID(),
            type,
            ...(type === "embed"
                ? { embed_code: "", title: "", height: 450 }
                : type === "image"
                  ? { asset_id: null, alt: "", caption: "" }
                  : { html: "" }),
        },
    ]);
}
function update(index, key, value) {
    replace(
        props.modelValue.map((block, i) =>
            i === index ? { ...block, [key]: value } : block,
        ),
    );
}
function move(index, step) {
    const blocks = [...props.modelValue];
    [blocks[index], blocks[index + step]] = [
        blocks[index + step],
        blocks[index],
    ];
    replace(blocks);
}
function remove(index) {
    replace(props.modelValue.filter((_, i) => i !== index));
}
function upload(event, block) {
    if (event.target.files[0]) emit("upload", event.target.files[0], block.id);
    event.target.value = "";
}
onMounted(() => {
    if (props.modelValue.length) return;
    const document = new DOMParser().parseFromString(
        props.legacyHtml || "",
        "text/html",
    );
    const blocks = [];
    for (const node of document.body.children) {
        const type =
            {
                H1: "heading",
                H2: "heading",
                H3: "subheading",
                BLOCKQUOTE: "quote",
                UL: "bullets",
                OL: "numbered",
            }[node.tagName] || "paragraph";
        const html = ["UL", "OL"].includes(node.tagName)
            ? [...node.children].map((item) => item.innerHTML).join("<br>")
            : node.innerHTML;
        blocks.push({ id: crypto.randomUUID(), type, html });
    }
    replace(
        blocks.length
            ? blocks
            : [{ id: crypto.randomUUID(), type: "paragraph", html: "" }],
    );
});
</script>
<template>
    <div
        class="article-block-editor"
        role="group"
        aria-label="Article body visual editor"
    >
        <p class="editor-guide">
            Write visually. Add text, images or embeds, then move blocks into
            the order you want.
        </p>
        <article
            v-for="(block, index) in modelValue"
            :key="block.id"
            class="article-block"
            :data-block-type="block.type"
        >
            <div class="block-heading">
                <span>{{ index + 1 }} · {{ labels[block.type] }}</span>
                <div>
                    <button
                        type="button"
                        :aria-label="`Move block ${index + 1} up`"
                        :disabled="index === 0"
                        @click="move(index, -1)"
                    >
                        ↑</button
                    ><button
                        type="button"
                        :aria-label="`Move block ${index + 1} down`"
                        :disabled="index === modelValue.length - 1"
                        @click="move(index, 1)"
                    >
                        ↓</button
                    ><button
                        type="button"
                        :aria-label="`Remove block ${index + 1}`"
                        @click="remove(index)"
                    >
                        Remove
                    </button>
                </div>
            </div>
            <template v-if="block.type === 'embed'"
                ><label :for="`embed-${block.id}`"
                    >Embed code {{ index + 1 }}</label
                ><textarea
                    :id="`embed-${block.id}`"
                    :value="block.embed_code"
                    rows="5"
                    spellcheck="false"
                    placeholder='<iframe src="https://www.youtube-nocookie.com/embed/…"></iframe>'
                    @input="update(index, 'embed_code', $event.target.value)"
                ></textarea>
                <div class="embed-fields">
                    <label
                        >Embed title<input
                            :value="block.title"
                            maxlength="300"
                            placeholder="Describe the video, chart or form"
                            @input="
                                update(index, 'title', $event.target.value)
                            " /></label
                    ><label
                        >Embed height (px)<input
                            :value="block.height"
                            type="number"
                            min="200"
                            max="2000"
                            @input="
                                update(
                                    index,
                                    'height',
                                    Number($event.target.value),
                                )
                            "
                    /></label>
                </div>
                <p class="block-help">
                    Paste code containing one iframe. Scripts, srcdoc, event
                    handlers and page styling are removed on save. Preview it
                    using “Preview saved draft”.
                </p></template
            >
            <template v-else-if="block.type === 'image'"
                ><img
                    v-if="previews[block.asset_id]"
                    :src="previews[block.asset_id]"
                    :alt="block.alt || 'Editorial image preview'" /><label
                    >Upload image for block {{ index + 1
                    }}<input
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        :disabled="uploading"
                        @change="upload($event, block)" /></label
                ><label
                    >Image alternative text<input
                        :value="block.alt"
                        maxlength="300"
                        @input="
                            update(index, 'alt', $event.target.value)
                        " /></label
                ><label
                    >Image caption (optional)<input
                        :value="block.caption"
                        maxlength="500"
                        @input="
                            update(index, 'caption', $event.target.value)
                        " /></label
            ></template>
            <RichTextInput
                v-else
                :model-value="block.html"
                :label="`${labels[block.type]} text ${index + 1}`"
                :class="`text-${block.type}`"
                @update:model-value="update(index, 'html', $event)"
            />
        </article>
        <div class="add-blocks" role="group" aria-label="Add article block">
            <span>Add a block</span
            ><button
                v-for="(label, type) in labels"
                :key="type"
                type="button"
                @click="add(type)"
            >
                + {{ label }}
            </button>
        </div>
        <details class="provider-help">
            <summary>Supported iframe providers</summary>
            <p>{{ (embedHosts || []).join(", ") }}</p>
            <p>
                Additional HTTPS providers can be enabled in the server
                configuration.
            </p>
        </details>
    </div>
</template>
<style scoped>
.article-block-editor {
    margin-top: 12px;
}
.editor-guide,
.block-help,
.provider-help {
    font-size: 12px;
    line-height: 1.8;
    color: var(--muted);
}
.editor-guide {
    margin: 8px 0 18px;
}
.article-block {
    border: 1px solid var(--line);
    background: var(--paper);
    border-radius: 12px;
    padding: 14px;
    margin: 14px 0;
    min-width: 0;
}
.block-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    font-size: 11px;
    font-weight: 700;
    margin-bottom: 12px;
    color: var(--muted);
}
.block-heading > div {
    display: flex;
    gap: 4px;
}
button {
    padding: var(--cuepath-button-padding-sm, 6px 12px);
    border: 1px solid var(--line);
    border-radius: var(--cuepath-button-radius, 5px);
    background: transparent;
    color: var(--ink);
    font-size: var(--cuepath-button-font-size, 12px);
    cursor: pointer;
    font-weight: var(--cuepath-button-font-weight, 600);
    min-height: var(--cuepath-button-height-sm, 32px);
    box-sizing: border-box;
}
button:disabled {
    opacity: 0.4;
    cursor: not-allowed;
}
button:hover {
    background: #8b87ea16;
}
.add-blocks {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    padding: 18px 0;
}
.add-blocks > span {
    flex-basis: 100%;
    font-weight: 700;
    font-size: 12px;
    margin-bottom: 4px;
}
label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    margin: 12px 0;
}
textarea,
input {
    width: 100%;
    min-width: 0;
    margin-top: 7px;
    padding: 10px;
    border: 1px solid var(--line);
    border-radius: 7px;
    background: var(--paper);
    color: var(--ink);
    font: 13px/1.7 inherit;
}
textarea {
    font: 12px/1.7 monospace;
    resize: vertical;
}
.embed-fields {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 140px;
    gap: 14px;
}
img {
    max-height: 300px;
    width: 100%;
    object-fit: contain;
    border-radius: 8px;
    margin: 12px 0;
}
.text-heading :deep(.rich-editable) {
    font-size: 25px;
    font-weight: 700;
}
.text-subheading :deep(.rich-editable) {
    font-size: 21px;
    font-weight: 700;
}
.text-quote :deep(.rich-editable) {
    border-left: 4px solid #8b87ea;
    font-style: italic;
}
.text-bullets :deep(.rich-editable),
.text-numbered :deep(.rich-editable) {
    padding-left: 28px;
}
.provider-help {
    margin-top: 12px;
    overflow-wrap: anywhere;
}
summary {
    cursor: pointer;
}
button:focus-visible,
input:focus-visible,
textarea:focus-visible,
summary:focus-visible {
    outline: 2px solid #8b87ea;
    outline-offset: 3px;
}
@media (max-width: 540px) {
    .embed-fields {
        grid-template-columns: 1fr;
    }
    .article-block {
        padding: 10px;
    }
}

@media (pointer: coarse), (max-width: 600px) {
    button {
        min-height: var(--cuepath-button-touch-size, 44px);
        min-width: var(--cuepath-button-touch-size, 44px);
    }
}
</style>
