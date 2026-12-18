<script setup>
import { computed } from "vue";
const props = defineProps({ kind: String });
const sections = {
    lower_third: ["Lower thirds", "studio-lower-thirds.jpg"],
    excerpt: ["Excerpts", "studio-excerpts.jpg"],
    song: ["Songs", "landing/studio-songs.webp"],
    ticker: ["Ticker", "landing/output-excerpt.webp"],
    live_input: ["Live Inputs", "landing/studio-media.jpg"],
    transcribe: ["Transcribe", "landing/studio-transcription.jpg"],
    video: ["Video", "landing/studio-media.jpg"],
    file: ["Files", "studio-documents.jpg"],
};
const section = computed(() => sections[props.kind]);
</script>

<template>
    <section class="workspace locked-section">
        <article class="panel locked-content" v-if="section">
            <header>
                <h2>{{ section[0] }}</h2>
                <a class="primary" href="/billing">Upgrade plan</a>
            </header>
            <img
                :src="'/marketing/' + section[1]"
                :alt="section[0] + ' production preview'"
            />
        </article>
        <article v-else class="panel locked-content">
            <h2>Bible is currently unavailable</h2>
        </article>
    </section>
</template>

<style scoped>
.locked-content {
    grid-column: 1 / -1;
    padding: 1rem;
    overflow: auto;
}
header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1rem;
}
img {
    display: block;
    max-width: 100%;
    max-height: 65vh;
    object-fit: contain;
    margin: auto;
}
</style>
