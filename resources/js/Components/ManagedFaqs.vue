<script setup>
defineProps({ faqs: { type: Array, default: () => [] } });
</script>
<template>
    <section
        v-if="faqs.length"
        class="managed-faqs"
        aria-label="Frequently asked questions"
    >
        <h2>Frequently asked questions</h2>
        <details v-for="faq in faqs" :key="faq.id">
            <summary>{{ faq.title }}</summary>
            <p>{{ faq.answer }}</p>
        </details>
    </section>
</template>
<style scoped>
.managed-faqs {
    margin: 40px auto;
    max-width: 900px;
    padding: 0 20px;
}
h2 {
    font-size: var(--cuepath-type-subheading);
    margin-bottom: 24px;
}
details {
    border-bottom: 1px solid #8990aa55;
    padding: 18px 0;
}
summary {
    font-weight: 700;
    cursor: pointer;
    line-height: 1.6;
}
p {
    white-space: pre-wrap;
    line-height: 1.8;
    margin-top: 12px;
}
summary:focus-visible {
    outline: 3px solid #8b87ea;
    outline-offset: 5px;
}
</style>
