<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from "vue";
import { ChevronDown } from "lucide-vue-next";
import pages from "../../content/public-destinations.json";

const entries = Object.entries(pages)
  .filter(([, entry]) => entry.anchor)
  .map(([, feature]) => ({
    ...feature,
    id: feature.anchor,
  }));
const groups = [...new Set(entries.map((entry) => entry.group))];
const index = ref(0);
const current = computed(() => entries[index.value]);
const expanded = ref(entries[0].group);
const heading = ref(null);

async function followLocation() {
  const position = entries.findIndex(
    (entry) => "#" + entry.id === location.hash,
  );
  index.value = Math.max(position, 0);
  expanded.value = current.value.group;
  if (position < 0) return;
  await nextTick();
  heading.value?.focus({ preventScroll: true });
  heading.value?.scrollIntoView({ block: "start" });
}
onMounted(() => {
  followLocation();
  window.addEventListener("hashchange", followLocation);
});
onBeforeUnmount(() => window.removeEventListener("hashchange", followLocation));
</script>

<template>
  <section id="features" aria-labelledby="feature-guide-title" class="glossary">
    <nav aria-labelledby="feature-guide-title" class="feature-index">
      <h2 id="feature-guide-title">Feature guide</h2>
      <div v-for="(group, i) in groups" :key="group" class="index-group">
        <button
          type="button"
          :aria-expanded="expanded === group"
          :aria-controls="'feature-group-' + i"
          @click="expanded = expanded === group ? '' : group"
        >
          {{ group }} <ChevronDown :size="16" aria-hidden="true" />
        </button>
        <ul v-show="expanded === group" :id="'feature-group-' + i">
          <li
            v-for="entry in entries.filter((item) => item.group === group)"
            :key="entry.id"
          >
            <a
              :href="'#' + entry.id"
              :aria-current="entry.id === current.id ? 'location' : undefined"
              >{{ entry.title }}</a
            >
          </li>
        </ul>
      </div>
    </nav>
    <article :aria-labelledby="current.id" class="feature-article">
      <h3 ref="heading" :id="current.id" tabindex="-1">
        {{ current.headline || current.title }}
      </h3>
      <p class="intro">{{ current.intro }}</p>
      <img
        v-if="current.image"
        :src="
          current.image.startsWith('/')
            ? current.image
            : '/marketing/studio-captures/' + current.image + '.webp'
        "
        :alt="current.alt"
        width="1440"
        height="808"
        loading="lazy"
      />
      <ol>
        <li v-for="step in current.sections" :key="step.title">
          <h4>{{ step.title }}</h4>
          <p>{{ step.text }}</p>
          <p v-if="step.label" class="comparison-label">{{ step.label }}</p>
          <div
            v-if="step.figures"
            class="step-images"
            :class="{ paired: step.source || step.figures.length > 1 }"
          >
            <blockquote v-if="step.source">
              <small>From the Word document</small>
              <h5>{{ step.source[0] }}</h5>
              <strong>{{ step.source[1] }}</strong>
              <p>{{ step.source[2] }}</p>
            </blockquote>
            <figure v-for="figure in step.figures" :key="figure.image">
              <img
                :src="
                  '/marketing/studio-captures/walkthrough/' +
                  figure.image +
                  '.webp'
                "
                :alt="figure.alt"
                loading="lazy"
                decoding="async"
              />
              <figcaption>{{ figure.caption }}</figcaption>
            </figure>
          </div>
          <details v-if="step.detail">
            <summary>See the full Studio screen</summary>
            <figure>
              <img
                :src="
                  '/marketing/studio-captures/walkthrough/' +
                  step.detail.image +
                  '.webp'
                "
                :alt="step.detail.alt"
                loading="lazy"
              />
              <figcaption>{{ step.detail.caption }}</figcaption>
            </figure>
          </details>
        </li>
      </ol>
      <nav class="sequence" aria-label="Feature sequence">
        <a v-if="index > 0" :href="'#' + entries[index - 1].id"
          >← Previous: {{ entries[index - 1].title }}</a
        >
        <a v-if="index < entries.length - 1" :href="'#' + entries[index + 1].id"
          >Next: {{ entries[index + 1].title }} →</a
        >
      </nav>
    </article>
  </section>
</template>

<style scoped>
.glossary {
  display: grid;
  grid-template-columns: minmax(13rem, 17rem) minmax(0, 1fr);
  align-items: start;
  gap: clamp(2rem, 5vw, 5rem);
  max-width: 76rem;
  margin: auto;
  padding: 3rem clamp(1rem, 4vw, 4rem);
  scroll-margin-top: 5rem;
}
.feature-index {
  position: sticky;
  top: 6rem;
  max-height: calc(100vh - 7rem);
  overflow: auto;
  padding: 0.5rem 1rem 1rem 0.25rem;
  border-right: 1px solid #c8d0e0;
}
.feature-index h2 {
  font-size: 1.5rem;
  margin: 0 0 1rem;
}
.index-group button,
.index-group a {
  display: flex;
  align-items: center;
  width: 100%;
  text-align: left;
  padding: 0.55rem 0.7rem;
  color: #132b67;
}
.index-group button {
  justify-content: space-between;
  background: transparent;
  border: 0;
  font: inherit;
  font-weight: 650;
  cursor: pointer;
}
.index-group button[aria-expanded="false"] svg {
  transform: rotate(-90deg);
}
.index-group ul {
  list-style: none;
  margin: 0 0 0.75rem;
  padding: 0 0 0 0.5rem;
}
.index-group a {
  text-decoration: none;
  border-inline-start: 3px solid transparent;
}
.index-group a[aria-current] {
  background: #eff2fa;
  border-color: #132b67;
  font-weight: 700;
}
.glossary :is(button, a):focus-visible {
  outline: 3px solid #132b67;
  outline-offset: -2px;
}
.feature-article h3 {
  font-size: clamp(1.75rem, 3vw, 2.6rem);
  margin: 0.25rem 0;
  scroll-margin-top: 6rem;
}
.feature-article .intro {
  font-size: 1.1rem;
  margin: 0.75rem 0 1.25rem;
}
.feature-article img {
  display: block;
  max-width: 100%;
  height: auto;
  border: 1px solid #c8d0e0;
  border-radius: 5px;
}
.feature-article ol {
  padding-left: 1.5rem;
  line-height: 1.55;
}
.feature-article li {
  margin-block: 1.3rem;
}
.feature-article h4,
.feature-article li p {
  margin: 0.25rem 0;
}
.sequence {
  display: flex;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 1rem;
  border-top: 1px solid #c8d0e0;
  padding-top: 1rem;
}
.sequence a {
  color: #132b67;
  text-decoration: underline;
}
.feature-article ol {
  list-style: decimal outside;
}
.feature-article li::marker,
.feature-article h4 {
  font-weight: 700;
}
.feature-article h4 {
  font-size: 1.18rem;
}
.feature-article .step-images {
  display: grid;
  gap: 1rem;
  margin: 1rem 0;
}
.feature-article .paired {
  grid-template-columns: repeat(2, minmax(0, 1fr));
}
.feature-article figure,
.feature-article blockquote {
  margin: 0;
  min-width: 0;
}
.feature-article blockquote {
  border-left: 3px solid #132b67;
  padding: 1rem;
  background: #f0f3f9;
}
.feature-article h5 {
  font-size: 1.2rem;
  margin: 0.6rem 0;
}
.feature-article figcaption {
  font-size: 0.9rem;
  margin-top: 0.5rem;
}
.feature-article summary {
  cursor: pointer;
  text-decoration: underline;
  margin-block: 0.8rem;
}
.comparison-label {
  font-weight: 650;
}
@media (max-width: 700px) {
  .feature-article .paired {
    grid-template-columns: 1fr;
  }
  .glossary {
    grid-template-columns: minmax(0, 1fr);
    gap: 1.5rem;
  }
  .feature-index {
    position: static;
    max-height: none;
    border-right: 0;
    border-bottom: 1px solid #c8d0e0;
  }
}
</style>
