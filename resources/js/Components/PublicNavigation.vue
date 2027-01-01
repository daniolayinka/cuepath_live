<script setup>
import { ref, onMounted, onBeforeUnmount } from "vue";
import { usePage } from "@inertiajs/vue3";
import { ChevronDown, Menu, X } from "lucide-vue-next";
import pages from "../../content/public-destinations.json";

const root = ref(null);
const mobileToggle = ref(null);
const mobile = ref(false);
const open = ref("");
const triggers = {};
const page = usePage();
const groups = ["Product", "Use cases", "Pricing", "Resources"];
function links(group) {
  return Object.entries(pages)
    .filter(([, item]) => item.group === group)
    .map(([path, item]) => ({ href: item.anchor ? "/features#" + item.anchor : "/" + path, label: item.title }));
}
const menus = {
  Product: [
    { links: [{ href: "/features#features", label: "All features" }] },
    ...["Prepare content", "Run the production", "Work together"].map(
      (title) => ({ title, links: links(title) }),
    ),
  ],
  "Use cases": [{ links: links("Use cases") }],
  Resources: [
    { links: [...links("Resources"), { href: "/blog", label: "Blog" }] },
  ],
};
function outside(event) {
  if (!root.value.contains(event.target)) {
    open.value = "";
    mobile.value = false;
  }
}
function escape() {
  if (open.value) {
    triggers[open.value]?.focus();
    open.value = "";
  } else if (mobile.value) {
    mobile.value = false;
    mobileToggle.value?.focus();
  }
}
onMounted(() => document.addEventListener("pointerdown", outside));
onBeforeUnmount(() => document.removeEventListener("pointerdown", outside));
</script>
<template>
  <header
    ref="root"
    class="cp-nav"
    @keydown.esc="escape"
    @focusout="
      (event) => {
        if (event.relatedTarget) outside({ target: event.relatedTarget });
      }
    "
  >
    <div class="cp-nav-inner">
      <a href="/" class="cp-brand" aria-label="CuePath home"
        ><img
          :src="'/brand/cuepath-white.svg'"
          width="38"
          height="32"
          alt=""
        />CuePath</a
      >
      <nav
        id="cp-main-menu"
        aria-label="Main navigation"
        :class="{ expanded: mobile }"
      >
        <a class="cp-menu-login" href="/start/login">Sign in</a>
        <template v-for="group in groups" :key="group">
          <a
            v-if="group === 'Pricing'"
            href="/pricing"
            :aria-current="
              page.url.split('?')[0] === '/pricing' ? 'page' : undefined
            "
            >Pricing</a
          >
          <div v-else>
            <button
              type="button"
              :ref="(el) => (triggers[group] = el)"
              :aria-expanded="open === group"
              :aria-controls="'cp-menu-' + groups.indexOf(group)"
              @click="open = open === group ? '' : group"
            >
              {{ group }} <ChevronDown :size="14" aria-hidden="true" />
            </button>
            <div
              v-show="open === group"
              :id="'cp-menu-' + groups.indexOf(group)"
              class="cp-flyout"
              :class="{ products: group === 'Product' }"
            >
              <div
                v-for="section in menus[group]"
                :key="section.title || group"
              >
                <strong v-if="section.title">{{ section.title }}</strong>
                <a
                  v-for="link in section.links"
                  :key="link.href"
                  :href="link.href"
                  @click="open = ''; mobile = false"
                  :aria-current="
                    page.url.split('?')[0] === link.href ? 'page' : undefined
                  "
                  >{{ link.label }}</a
                >
              </div>
            </div>
          </div>
        </template>
      </nav>
      <div class="cp-actions">
        <a href="/start/login">Sign in</a
        ><a href="/start/register" class="cp-start">Start free</a>
        <button
          ref="mobileToggle"
          class="cp-toggle"
          type="button"
          aria-controls="cp-main-menu"
          :aria-expanded="mobile"
          :aria-label="mobile ? 'Close navigation' : 'Open navigation'"
          @click="
            mobile = !mobile;
            open = '';
          "
        >
          <component :is="mobile ? X : Menu" :size="22" />
        </button>
      </div>
    </div>
  </header>
</template>
<style scoped>
.cp-nav {
  position: sticky;
  top: 0;
  z-index: 45;
  background: #132b67;
  color: white;
  font:
    500 14px/1.4 Arial,
    sans-serif;
  border-bottom: 1px solid #526592;
}
.cp-nav .cp-nav-inner {
  width: min(calc(100% - 96px), 1312px);
  margin: auto;
  min-height: 80px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  position: relative;
}
.cp-nav a,
.cp-nav button {
  color: inherit;
  text-decoration: none;
  font: inherit;
}
.cp-nav .cp-brand {
  display: flex;
  align-items: center;
  gap: 8px;
  font: 700 28px/1 var(--cuepath-font-display);
}
.cp-nav nav,
.cp-actions {
  display: flex;
  gap: 20px;
  align-items: center;
}
.cp-nav button {
  cursor: pointer;
  background: transparent;
  border: 0;
  display: inline-flex;
  align-items: center;
  gap: 4px;
}
.cp-nav nav > a,
.cp-nav nav button,
.cp-actions > a {
  padding: 12px 4px;
}
.cp-nav .cp-start {
  background: #a9bd00;
  color: #101319;
  border-radius: 5px;
  padding: 10px 18px;
  font-weight: 700;
}
.cp-nav a:hover,
.cp-nav button:hover,
.cp-nav [aria-current="page"] {
  text-decoration: underline;
  text-underline-offset: 4px;
}
.cp-nav :focus-visible {
  outline: 3px solid #bdcaff;
  outline-offset: 3px;
}
.cp-nav .cp-flyout {
  position: absolute;
  top: calc(50% + 23px);
  background: white;
  color: #132b67;
  padding: 16px;
  box-shadow: 0 8px 25px #12295030;
  border: 1px solid #d6dbe5;
  border-radius: 6px;
  min-width: 205px;
}
.cp-flyout a,
.cp-flyout strong {
  display: block;
  padding: 8px;
}
.cp-nav .products {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  width: min(720px, 100%);
  left: 50%;
  transform: translateX(-50%);
}
.products > div:first-child {
  grid-column: 1/-1;
  border-bottom: 1px solid #d6dbe5;
  margin-bottom: 8px;
}
.cp-nav .cp-toggle {
  display: none;
}
@media (max-width: 850px) {
  .cp-nav .cp-nav-inner {
    width: calc(100% - 32px);
    min-height: 64px;
    gap: 8px;
  }
  .cp-nav .cp-brand {
    font-size: 22px;
  }
  .cp-nav .cp-brand img {
    width: 28px;
  }
  .cp-actions {
    gap: 8px;
  }
  .cp-nav .cp-toggle {
    display: inline-flex;
    padding: 10px;
  }
  .cp-nav nav {
    display: none;
  }
  .cp-nav nav.expanded {
    display: block;
    position: absolute;
    top: 100%;
    left: -16px;
    right: -16px;
    background: #132b67;
    padding: 12px 20px;
    max-height: calc(100dvh - 64px);
    overflow: auto;
  }
  .cp-nav nav > a,
  .cp-nav nav button {
    display: flex;
    width: 100%;
    padding: 12px;
  }
  .cp-nav .cp-flyout {
    position: static;
    transform: none;
    width: 100%;
    min-width: 0;
    box-sizing: border-box;
  }
  .cp-nav .products {
    display: block;
  }
  .cp-nav .cp-start {
    padding: 9px 12px;
  }
}
.cp-nav nav > .cp-menu-login { display: none; }
@media (max-width: 380px) {
  .cp-actions > a:first-child { display: none; }
  .cp-nav nav > .cp-menu-login { display: flex; }
  .cp-actions > .cp-start, .cp-actions > .cp-toggle {
    min-height: 44px;
    box-sizing: border-box;
    align-items: center;
    display: inline-flex;
    white-space: nowrap;
  }
}
</style>
