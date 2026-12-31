<script setup>
import BrandLogo from "../Components/BrandLogo.vue";
import PublicSeo from "../Components/PublicSeo.vue";

defineProps({
    content: Object,
    seo: Object,
    preview: Boolean,
    backUrl: String,
});
</script>

<template>
    <div class="policy-page">
        <PublicSeo :seo="seo" />
        <header>
            <a href="/" aria-label="CuePath home"><BrandLogo /> CuePath</a>
        </header>
        <main>
            <aside v-if="preview">
                Private preview · <a :href="backUrl">Back to editor</a>
            </aside>
            <h1>{{ content.title }}</h1>
            <article v-html="content.body_html"></article>
        </main>
    </div>
</template>

<style scoped>
.policy-page {
    min-height: 100vh;
    background: white;
    color: #152345;
    font: 1rem/1.65 system-ui, sans-serif;
}
header, main {
    max-width: 72ch;
    margin-inline: auto;
    padding: 1.5rem;
}
header a {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    color: inherit;
    font-weight: 700;
    text-decoration: none;
}
main { padding-bottom: 4rem; overflow-wrap: anywhere; }
h1 { line-height: 1.15; }
article :deep(h2) { margin-top: 2rem; line-height: 1.25; }
article :deep(a) { text-decoration: underline; }
</style>
