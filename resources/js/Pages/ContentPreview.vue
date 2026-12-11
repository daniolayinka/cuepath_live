<script setup>
import PublicSeo from "../Components/PublicSeo.vue";
import ManagedFaqs from "../Components/ManagedFaqs.vue";
defineProps({ kind: String, content: Object, backUrl: String, seo: Object });
</script>
<template>
    <main class="preview">
        <PublicSeo :seo="seo" /><a :href="backUrl">← Back to editor</a>
        <p>PRIVATE PREVIEW · SAVED DRAFT</p>
        <ManagedFaqs v-if="kind === 'faq'" :faqs="[{ id: 0, ...content }]" />
        <article v-else>
            <h1>{{ content.title }}</h1>
            <p>{{ content.hero_description }}</p>
            <p>Search title: {{ seo.title }}</p>
            <p>Description: {{ seo.description }}</p>
            <p>Canonical: {{ seo.canonical }}</p>
            <p>Robots: {{ seo.robots }}</p>
        </article>
    </main>
</template>
<style scoped>
.preview {
    min-height: 100vh;
    padding: 48px max(24px, calc((100vw - 900px) / 2));
    background: #f3f4fa;
    color: #171d35;
    font:
        15px/1.8 Arial,
        sans-serif;
}
a {
    text-decoration: underline;
}
article {
    margin-top: 35px;
}
h1 {
    font:
        700 36px "CuePath Display",
        sans-serif;
}
</style>
