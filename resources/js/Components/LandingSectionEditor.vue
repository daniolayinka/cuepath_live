<script setup>
import { workspaceCardImageKey } from "../lib/workspace-card-image";
import sections from "../../content/landing-sections.json";
const copy = defineModel("copy", { type: Object, required: true });
const images = defineModel("images", { type: Object, required: true });
defineProps({ previews: Object, errors: Object, uploading: Boolean, uploadFeedback: Object });
defineEmits(["upload"]);
function visibleImages(fields) {
    const selectedKey = workspaceCardImageKey(images.value);
    return fields.filter(field => !["feature_workspace_owner", "feature_workspace_member"].includes(field.key) || field.key === selectedKey);
}
function restoreImage(key, alt) {
    images.value[key] = { asset_id: null, alt };
}
</script>

<template>
    <section class="cms-panel landing-editor">
        <h2>Landing page sections</h2>
        <p class="help">
            Edit each section below, then save the draft and use Preview saved
            draft to review it. Publish the saved draft to apply your changes.
            Line breaks in headings are preserved.
        </p>
        <p class="help">
            The introduction heading and text above control the hero. Plan
            names, prices and limits are managed under Plans. FAQ questions and
            answers are managed under FAQs.
        </p>
        <details v-for="section in sections" :key="section.key">
            <summary>{{ section.title }}</summary>
            <div class="section-fields">
                <div v-for="field in section.copy" :key="field.key">
                    <label :for="`landing-${field.key}`">{{
                        field.label
                    }}</label>
                    <textarea
                        :id="`landing-${field.key}`"
                        v-model="copy[field.key]"
                        :rows="field.default.length > 100 ? 3 : 2"
                        maxlength="2000"
                        required
                    />
                    <p
                        v-if="errors[`landing_copy.${field.key}`]"
                        class="error"
                        role="alert"
                    >
                        {{ errors[`landing_copy.${field.key}`] }}
                    </p>
                </div>
                <fieldset v-for="field in visibleImages(section.images)" :key="field.key">
                    <legend>{{ field.label }}</legend>
                    <img
                        class="section-image"
                        :src="
                            images[field.key]?.asset_id
                                ? previews[field.key]
                                : field.default
                        "
                        :alt="images[field.key]?.alt || field.alt"
                    />
                    <label :for="`upload-${field.key}`">Replace image</label>
                    <input
                        :id="`upload-${field.key}`"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        :disabled="uploading"
                        @change="
                            (event) => {
                                if (event.target.files[0])
                                    $emit(
                                        'upload',
                                        event.target.files[0],
                                        field.key,
                                    );
                                event.target.value = '';
                            }
                        "
                    />
                    <p class="help">
                        JPG, PNG or WebP, up to 5 MB. Keep a similar aspect
                        ratio for the best fit.
                    </p>
                    <template v-if="uploadFeedback?.slot === 'landing' && uploadFeedback.key === field.key">
                        <p v-if="uploadFeedback.error" class="error" role="alert">{{ uploadFeedback.error }}</p>
                        <p v-else-if="uploadFeedback.message" role="status">{{ uploadFeedback.message }}</p>
                    </template>
                    <label :for="`alt-${field.key}`">Alternative text</label>
                    <input
                        :id="`alt-${field.key}`"
                        v-model="images[field.key].alt"
                        maxlength="300"
                        required
                    />
                    <p
                        v-for="key in ['asset_id', 'alt']"
                        v-show="errors[`landing_images.${field.key}.${key}`]"
                        :key="key"
                        class="error"
                        role="alert"
                    >
                        {{ errors[`landing_images.${field.key}.${key}`] }}
                    </p>
                    <button
                        v-if="images[field.key]?.asset_id"
                        type="button"
                        @click="restoreImage(field.key, field.alt)"
                    >
                        Restore original image
                    </button>
                </fieldset>
            </div>
        </details>
    </section>
</template>

<style scoped>
.landing-editor details {
    border-top: 1px solid var(--line);
    padding: 18px 0;
}
.landing-editor summary {
    cursor: pointer;
    font-weight: 600;
}
.section-fields {
    display: grid;
    gap: 22px;
    padding-top: 22px;
}
.section-fields label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 8px;
}
.section-fields :is(input, textarea) {
    width: 100%;
    padding: 12px;
    border: 1px solid var(--line);
    border-radius: 8px;
    color: inherit;
    background: transparent;
    font: inherit;
}
.section-fields textarea {
    resize: vertical;
}
.section-fields fieldset {
    padding: 18px;
    border: 1px solid var(--line);
    border-radius: 10px;
    min-width: 0;
}
.section-fields legend {
    font-size: 13px;
    padding: 0 8px;
}
.section-image {
    max-width: 100%;
    max-height: 260px;
    display: block;
    object-fit: contain;
    margin-bottom: 18px;
    border-radius: 8px;
}
.help {
    font-size: 12px;
    line-height: 1.6;
    opacity: 0.8;
}
.error {
    color: #f49caa;
    font-size: 12px;
}
.section-fields button {
    margin-top: 12px;
    padding: var(--cuepath-button-padding-sm, 6px 12px);
    border: 1px solid var(--line);
    border-radius: var(--cuepath-button-radius, 5px);
    background: transparent;
    color: inherit;
    cursor: pointer;
    font-size: var(--cuepath-button-font-size, 12px);
    font-weight: var(--cuepath-button-font-weight, 600);
    min-height: var(--cuepath-button-height-sm, 32px);
    box-sizing: border-box;
}

@media (pointer: coarse), (max-width: 600px) {
    .section-fields button {
        min-height: var(--cuepath-button-touch-size, 44px);
        min-width: var(--cuepath-button-touch-size, 44px);
    }
}
</style>
