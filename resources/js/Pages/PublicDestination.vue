<script setup>
import { computed, ref } from "vue";
import PublicNavigation from "../Components/PublicNavigation.vue";
import PublicSeo from "../Components/PublicSeo.vue";
import pages from "../../content/public-destinations.json";
import endorsements from "../../content/testimonials.json";
const props = defineProps({
  path: String,
  content: Object,
  seo: Object,
  faqs: Array,
  resourceImage: Object,
});
const page = computed(() => pages[props.path]);
const guides = Object.entries(pages).filter(
  ([, p]) => p.group === "Help guides",
);
const partners = ref(null);
function slide(direction) {
  partners.value?.scrollBy({
    left: direction * partners.value.clientWidth,
    behavior: matchMedia("(prefers-reduced-motion: reduce)").matches
      ? "instant"
      : "smooth",
  });
}
</script>
<template>
  <div class="destination">
    <PublicSeo :seo="seo" /><a href="#main-content" class="skip"
      >Skip to content</a
    ><PublicNavigation />
    <main id="main-content">
      <div class="intro" :class="{ illustrated: page.image }">
        <div>
          <a v-if="path.startsWith('features/')" href="/features"
            >All features</a
          ><a v-else-if="path.startsWith('docs/')" href="/docs">Help Center</a>
          <h1>{{ content.hero_title ?? page.title }}</h1>
          <p>{{ content.hero_description ?? page.intro }}</p>
        </div>
        <img
          v-if="page.image"
          :src="
            resourceImage?.url ?? (page.image.startsWith('/')
              ? page.image
              : '/marketing/studio-captures/' + page.image + '.webp')
          "
          :srcset="resourceImage?.url ? [480, 960, 1600].map(w => resourceImage.url + '?w=' + w + ' ' + w + 'w').join(', ') : undefined"
          sizes="(max-width: 700px) 100vw, 50vw"
          :alt="resourceImage?.alt ?? page.alt"
        />
      </div>
      <div class="reading">
        <section v-for="section in page.sections" :key="section.title">
          <h2>{{ section.title }}</h2>
          <p>{{ section.text }}</p>
        </section>
        <template v-if="path === 'docs'"
          ><section v-for="[slug, guide] in guides" :key="slug">
            <h2>
              <a :href="'/' + slug">{{ guide.title }}</a>
            </h2>
            <p>{{ guide.intro }}</p>
          </section></template
        >
        <template v-if="path === 'faq'"
          ><details v-for="faq in faqs" :key="faq.id">
            <summary>{{ faq.title }}</summary>
            <p>{{ faq.answer }}</p>
          </details></template
        >
        <template v-if="path === 'testimonials'">
          <figure v-for="quote in endorsements.quotes" :key="quote.name">
            <blockquote>{{ quote.text }}</blockquote>
            <figcaption>{{ quote.name }} · {{ quote.organisation }}</figcaption>
          </figure>
          <p v-if="!endorsements.quotes.length">
            Testimonials will appear here as they are published.
          </p>
          <section id="trusted-by">
            <h2>Those who trusted us</h2>
            <template v-if="endorsements.partners.length"
              ><ul
                ref="partners"
                aria-label="Partners"
                class="partners"
                tabindex="0"
              >
                <li
                  v-for="partner in endorsements.partners"
                  :key="partner.name"
                >
                  <img :src="partner.logo" alt="" />{{ partner.name }}
                </li>
              </ul>
              <div v-if="endorsements.partners.length > 1" class="controls">
                <button @click="slide(-1)">Previous partners</button
                ><button @click="slide(1)">Next partners</button>
              </div></template
            >
            <p v-else>
              Partner names and logos will appear here as they are published.
            </p>
          </section></template
        >
      </div>
    </main>
    <footer>
      <a href="/privacy-policy">Privacy policy</a><a href="/terms-of-service">Terms of service</a>
      <a href="/">CuePath</a><a href="/docs">Help Center</a
      ><a href="/pricing">View plans</a>
    </footer>
  </div>
</template>
<style scoped>
.destination {
  background: #fff;
  color: #131722;
  min-height: 100vh;
  font-family: Arial, sans-serif;
}
.destination main,
.destination footer {
  width: min(90%, 1180px);
  margin: auto;
}
.intro {
  padding: clamp(40px, 7vw, 100px) 0;
  border-bottom: 1px solid #cbd3e0;
}
.illustrated {
  display: grid;
  grid-template-columns: minmax(0, 0.9fr) minmax(0, 1.1fr);
  align-items: center;
  gap: 5%;
}
.intro img {
  aspect-ratio: 16 / 9;
  width: 100%;
  max-height: 400px;
  object-fit: contain;
  background: #f2f4f9;
}
h1,
h2 {
  font-family: var(--cuepath-font-display);
  color: #132b67;
  line-height: 1.13;
}
h1 {
  font-size: var(--cuepath-type-page-title);
  margin: 14px 0;
}
h2 {
  font-size: var(--cuepath-type-subheading);
  margin: 0 0 12px;
}
.intro p {
  font-size: var(--cuepath-type-lead);
  max-width: 60ch;
}
.destination p {
  line-height: 1.65;
}
.reading {
  max-width: 760px;
  padding: 32px 0 64px;
}
.reading section,
.reading details {
  padding: 22px 0;
  border-bottom: 1px solid #d4dae4;
}
summary {
  cursor: pointer;
  font-weight: 700;
}
.destination a {
  color: inherit;
}
.destination footer,
.controls {
  display: flex;
  gap: 20px;
  padding-block: 22px;
}
.partners {
  display: flex;
  list-style: none;
  overflow-x: auto;
  scroll-snap-type: x mandatory;
  gap: 24px;
  padding: 12px;
}
.partners li {
  flex: 0 0 180px;
  scroll-snap-align: start;
  text-align: center;
}
.partners img {
  display: block;
  max-width: 100%;
  height: 72px;
  object-fit: contain;
  margin: auto auto 10px;
}
.skip {
  position: absolute;
  left: -9999px;
}
.skip:focus {
  position: fixed;
  left: 12px;
  top: 12px;
  background: white;
  padding: 8px;
  z-index: 60;
}
@media (max-width: 700px) {
  .illustrated {
    grid-template-columns: 1fr;
    gap: 20px;
  }
}
@media (max-width: 850px) {
    .intro a, footer a {
        display: inline-flex;
        align-items: center;
        min-height: 44px;
    }
}
</style>
