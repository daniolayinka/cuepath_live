<script setup>
import { Head } from "@inertiajs/vue3";
import BrandLogo from "../Components/BrandLogo.vue";
import PublicSeo from "../Components/PublicSeo.vue";
import ManagedFaqs from "../Components/ManagedFaqs.vue";
defineProps({
    article: Object,
    articles: Object,
    content: Object,
    seo: Object,
    preview: Boolean,
    backUrl: String,
    appUrl: String,
    faqs: Array,
});
const date = (value) =>
    value
        ? new Date(
              value.includes("T") ? value : value.replace(" ", "T") + "Z",
          ).toLocaleDateString("en-NG", {
              dateStyle: "long",
              timeZone: "Africa/Lagos",
          })
        : "Draft";
</script>
<template>
    <div class="blog-site">
        <PublicSeo :seo="seo" />
        <Head><link rel="stylesheet" href="/marketing/fonts.css" /></Head>
        <a class="skip" href="#blog-main">Skip to content</a>
        <div v-if="preview" class="preview-banner">
            Private preview · saved draft <a :href="backUrl">Back to editor</a>
        </div>
        <header>
            <a href="/" class="brand"><BrandLogo /><strong>CuePath</strong></a>
            <nav aria-label="Public navigation">
                <a href="/features">Features</a><a href="/pricing">Pricing</a
                ><a href="/blog" aria-current="page">Blog</a
                ><a :href="'/start/login'">Sign in</a>
            </nav>
        </header>
        <main id="blog-main">
            <article v-if="article" class="article">
                <a href="/blog" class="back">← All articles</a>
                <p class="kicker">CUEPATH JOURNAL</p>
                <h1>{{ article.title }}</h1>
                <p class="excerpt">{{ article.excerpt }}</p>
                <p class="byline">
                    By {{ article.author }} · {{ date(article.published_at) }}
                </p>
                <img
                    v-if="article.cover_url"
                    class="cover"
                    :src="article.cover_url"
                    :alt="article.cover_image_alt"
                />
                <div class="article-body" v-html="article.body_html"></div>
            </article>
            <template v-else>
                <section class="blog-heading">
                    <p class="kicker">CUEPATH JOURNAL</p>
                    <h1>
                        {{
                            content?.hero_title ||
                            "From preparation to presentation."
                        }}
                    </h1>
                    <p>{{ content?.hero_description }}</p>
                </section>
                <div v-if="articles?.data.length" class="posts">
                    <article v-for="post in articles.data" :key="post.url">
                        <a :href="post.url"
                            ><img
                                v-if="post.cover_url"
                                :src="post.cover_url"
                                :alt="post.cover_image_alt"
                            />
                            <div class="post-copy">
                                <p class="byline">
                                    {{ date(post.published_at) }}
                                </p>
                                <h2>{{ post.title }}</h2>
                                <p>{{ post.excerpt }}</p>
                                <span>Read article →</span>
                            </div></a
                        >
                    </article>
                </div>
                <p v-else class="empty">Our first articles are on the way.</p>
                <nav
                    v-if="articles"
                    class="pagination"
                    aria-label="Blog pagination"
                >
                    <a
                        v-if="articles.prev_page_url"
                        :href="articles.prev_page_url"
                        >← Previous</a
                    ><span
                        >Page {{ articles.current_page }} of
                        {{ articles.last_page }}</span
                    ><a
                        v-if="articles.next_page_url"
                        :href="articles.next_page_url"
                        >Next →</a
                    >
                </nav>
                <ManagedFaqs :faqs="faqs" />
            </template>
        </main>
        <footer><a href="/">CuePath</a><a href="/privacy-policy">Privacy policy</a> <a href="/terms-of-service">Terms of service</a><span>From cue to screen.</span></footer>
    </div>
</template>
<style scoped>
.blog-site {
    min-height: 100vh;
    background: #f8f9fd;
    color: #171d35;
    font-family: "Plus Jakarta Sans", Arial, sans-serif;
}
header,
footer {
    max-width: 1180px;
    margin: auto;
    padding: 26px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
}
a {
    color: inherit;
    text-decoration: none;
}
.brand {
    display: flex;
    align-items: center;
    gap: 10px;
    font:
        700 26px "CuePath Display",
        sans-serif;
}
.brand :deep(svg) {
    width: 40px;
    height: 40px;
}
nav {
    display: flex;
    flex-wrap: wrap;
    gap: 24px;
    font-size: 13px;
}
nav a:hover,
.article-body :deep(a) {
    text-decoration: underline;
}
main {
    max-width: 1180px;
    margin: 0 auto;
    padding: 20px 24px 80px;
}
.blog-heading {
    padding: 70px 0 50px;
    max-width: 800px;
}
h1 {
    font: var(--cuepath-weight-heading) var(--cuepath-type-page-title)/1.15
        var(--cuepath-font-display);
    letter-spacing: normal;
    margin: 16px 0 24px;
    overflow-wrap: anywhere;
}
.kicker {
    font-size: 11px;
    letter-spacing: 0.2em;
    font-weight: 800;
    color: #626b83;
}
.blog-heading > p:last-child,
.excerpt {
    color: #626b83;
    font-size: var(--cuepath-type-lead);
    line-height: 1.8;
}
.posts {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 24px;
}
.posts article {
    border: 1px solid #e1e4ee;
    border-radius: 18px;
    background: white;
    overflow: hidden;
}
.posts img {
    width: 100%;
    height: 210px;
    object-fit: cover;
}
.post-copy {
    padding: 24px;
}
.post-copy h2 {
    font-family: var(--cuepath-font-display);
    font-weight: var(--cuepath-weight-secondary);
    letter-spacing: normal;
    font-size: var(--cuepath-type-card-title);
    line-height: 1.4;
    margin: 14px 0;
}
.post-copy p {
    font-size: 13px;
    line-height: 1.8;
    color: #626b83;
}
.post-copy span {
    display: block;
    margin-top: 22px;
    font-weight: 700;
    font-size: 12px;
}
.article {
    max-width: 800px;
    margin: 28px auto;
}
.back {
    display: inline-block;
    font-size: 13px;
    margin-bottom: 40px;
}
.byline {
    font-size: 12px;
    color: #626b83;
    margin: 18px 0 30px;
}
.cover {
    width: 100%;
    max-height: 520px;
    object-fit: cover;
    border-radius: 18px;
    margin: 20px 0 35px;
}
.article-body {
    font-size: var(--cuepath-type-article);
    line-height: 1.9;
    overflow-wrap: anywhere;
}
.article-body :deep(h1),
.article-body :deep(h2),
.article-body :deep(h3) {
    font-family: "CuePath Display", sans-serif;
    line-height: 1.35;
    margin: 36px 0 18px;
}
.article-body :deep(h1) {
    font-size: var(--cuepath-type-content-title);
}
.article-body :deep(h2) {
    font-size: var(--cuepath-type-subheading);
}
.article-body :deep(h3) {
    font-size: var(--cuepath-type-card-title);
}
.article-body :deep(p),
.article-body :deep(ul),
.article-body :deep(ol) {
    margin: 18px 0;
}
.article-body :deep(ul),
.article-body :deep(ol) {
    padding-left: 26px;
    list-style: revert;
}
.article-body :deep(.article-embed) {
    margin: 28px 0;
}
.article-body :deep(iframe) {
    width: 100%;
    max-width: 100%;
    border: 0;
    border-radius: 12px;
    background: #eef0f6;
}
.article-body :deep(.article-image img) {
    width: 100%;
    height: auto;
    border-radius: 12px;
}
.article-body :deep(figcaption) {
    color: #626b83;
    font-size: 12px;
    text-align: center;
    margin-top: 10px;
}
.article-body :deep(pre) {
    overflow: auto;
    background: #e8eaf4;
    padding: 20px;
    border-radius: 10px;
}
.article-body :deep(blockquote) {
    border-left: 4px solid #8b87ea;
    padding: 8px 24px;
    margin: 26px 0;
}
.pagination {
    margin: 32px 0;
    justify-content: center;
}
.empty {
    padding: 60px 20px;
    border: 1px solid #e1e4ee;
    border-radius: 18px;
    text-align: center;
}
footer {
    border-top: 1px solid #e1e4ee;
    font-size: 13px;
    color: #626b83;
}
.preview-banner {
    padding: 14px 24px;
    background: #d4ef55;
    font-size: 13px;
    display: flex;
    justify-content: center;
    gap: 30px;
}
.preview-banner a {
    text-decoration: underline;
    font-weight: 700;
}
.skip {
    position: absolute;
    top: -100px;
    left: 20px;
    padding: 15px;
    background: #d4ef55;
    z-index: 10;
}
.skip:focus {
    top: 10px;
}
a:focus-visible {
    outline: 3px solid #8b87ea;
    outline-offset: 4px;
}
@media (max-width: 800px) {
    .posts {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 540px) {
    .posts {
        grid-template-columns: 1fr;
    }
    header {
        align-items: flex-start;
        flex-wrap: wrap;
    }
    header nav {
        gap: 18px;
    }
    main {
        padding-inline: 20px;
    }
    .blog-heading {
        padding-top: 35px;
    }
}
</style>
