<script setup>
import { Head } from "@inertiajs/vue3";
defineProps({ seo: Object });
</script>
<template>
    <Head v-if="seo" :title="seo.title">
        <meta
            head-key="description"
            name="description"
            :content="seo.description"
        />
        <meta head-key="robots" name="robots" :content="seo.robots" />
        <link head-key="canonical" rel="canonical" :href="seo.canonical" />
        <meta
            head-key="og:title"
            property="og:title"
            :content="seo.social_title"
        />
        <meta
            head-key="og:description"
            property="og:description"
            :content="seo.social_description"
        />
        <meta head-key="og:url" property="og:url" :content="seo.canonical" />
        <meta head-key="og:type" property="og:type" :content="seo.type" />
        <meta
            head-key="twitter:card"
            name="twitter:card"
            :content="seo.social_image ? 'summary_large_image' : 'summary'"
        />
        <meta
            v-if="seo.social_image"
            head-key="og:image"
            property="og:image"
            :content="seo.social_image"
        />
        <meta
            v-if="seo.social_image"
            head-key="og:image:alt"
            property="og:image:alt"
            :content="seo.social_image_alt"
        />
        <meta
            v-if="seo.social_image"
            head-key="twitter:image"
            name="twitter:image"
            :content="seo.social_image"
        />
    </Head>
</template>
