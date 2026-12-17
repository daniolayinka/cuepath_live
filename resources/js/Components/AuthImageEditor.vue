<script setup>
const images = defineModel({ type: Object, required: true });
defineProps({
    slots: Object,
    previews: Object,
    errors: Object,
    uploading: Boolean,
});
defineEmits(["upload"]);
const defaults = {
    scripture: "/marketing/landing/output-scripture.webp",
    lyrics: "/marketing/landing/studio-songs.webp",
    live_graphics: "/marketing/landing/output-speaker.webp",
    transcription: "/marketing/landing/studio-transcription.jpg",
};
</script>

<template>
    <section class="cms-panel auth-image-editor">
        <h2>Authentication scenario images</h2>
        <p>
            Replace the images shown beside sign-in, registration and account
            recovery. Save and preview the draft, then publish to make it
            visible. Resetting a slot restores its screenshot or source diagram
            after publishing.
        </p>
        <fieldset v-for="(label, slot) in slots" :key="slot">
            <legend>{{ label }}</legend>
            <img
                v-if="images[slot]?.asset_id && previews[slot]"
                :src="previews[slot].url"
                :alt="images[slot].alt || label"
            />
            <img
                v-else-if="defaults[slot]"
                :src="defaults[slot]"
                :alt="label"
            />
            <p v-else>Default source-routing diagram</p>
            <label :for="`auth-upload-${slot}`">Replace image</label>
            <input
                :id="`auth-upload-${slot}`"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                :disabled="uploading"
                @change="
                    (event) => {
                        if (event.target.files[0])
                            $emit('upload', event.target.files[0], slot);
                        event.target.value = '';
                    }
                "
            />
            <p class="help">
                JPG, PNG or WebP, up to 5 MB. Use a clear capture with no
                private customer information.
            </p>
            <label :for="`auth-alt-${slot}`">Alternative text</label>
            <input
                :id="`auth-alt-${slot}`"
                v-model="images[slot].alt"
                maxlength="300"
                :required="Boolean(images[slot]?.asset_id)"
            />
            <p
                v-for="field in ['asset_id', 'alt']"
                v-show="errors[`auth_images.${slot}.${field}`]"
                :key="field"
                role="alert"
                class="error"
            >
                {{ errors[`auth_images.${slot}.${field}`] }}
            </p>
            <button
                v-if="images[slot]?.asset_id"
                type="button"
                @click="images[slot] = { asset_id: null, alt: '' }"
            >
                Reset to default
            </button>
        </fieldset>
    </section>
</template>

<style scoped>
fieldset {
    margin: 24px 0;
    padding: 18px;
    border: 1px solid var(--line);
    border-radius: 12px;
    min-width: 0;
}
img {
    display: block;
    width: 100%;
    max-height: 280px;
    object-fit: contain;
    margin-bottom: 16px;
}
label {
    display: block;
    margin: 12px 0 6px;
    font-weight: 700;
}
input {
    box-sizing: border-box;
    width: 100%;
    padding: 10px;
    color: var(--ink);
    background: var(--paper);
    border: 1px solid var(--line);
    border-radius: 8px;
}
button {
    margin-top: 12px;
    padding: var(--cuepath-button-padding-sm, 6px 12px);
    color: var(--ink);
    background: transparent;
    border: 1px solid var(--line);
    border-radius: var(--cuepath-button-radius, 5px);
    cursor: pointer;
    font-size: var(--cuepath-button-font-size, 12px);
    font-weight: var(--cuepath-button-font-weight, 600);
    min-height: var(--cuepath-button-height-sm, 32px);
    box-sizing: border-box;
}
.help {
    font-size: 12px;
}
.error {
    color: var(--cuepath-error, #b42318);
}

@media (pointer: coarse), (max-width: 600px) {
    button {
        min-height: var(--cuepath-button-touch-size, 44px);
        min-width: var(--cuepath-button-touch-size, 44px);
    }
}
</style>
