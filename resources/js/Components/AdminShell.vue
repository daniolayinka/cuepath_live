<script setup>
import { Head, Link, useForm } from "@inertiajs/vue3";
import {
    LayoutDashboard,
    Users,
    CreditCard,
    ScrollText,
    ArrowUpRight,
    ShieldCheck,
    FileText,
    MessageCircle,
    BookOpen,
} from "lucide-vue-next";
import BrandLogo from "./BrandLogo.vue";
import AdminAppearance from "./AdminAppearance.vue";
import { useAdminTheme } from "../lib/admin-theme";
defineProps({
    navigation: Array,
    staffRole: String,
    urls: Object,
    section: String,
    title: String,
    badge: { type: String, default: "Editorial workspace" },
});
const logout = useForm({});
const theme = useAdminTheme();
const icons = {
    overview: LayoutDashboard,
    accounts: Users,
    staff: ShieldCheck,
    payments: CreditCard,
    audit: ScrollText,
    plans: CreditCard,
    marketing: Users,
    campaigns: ScrollText,
    operations: LayoutDashboard,
    "content.pages": FileText,
    "content.faqs": MessageCircle,
    "content.posts": BookOpen,
};
</script>
<template>
    <main
        class="admin-shell"
        :class="{
            'dark-mode': theme === 'dark',
            'aurora-mode': theme === 'aurora',
        }"
    >
        <Head :title="`${title} · CuePath Admin`"
            ><meta name="robots" content="noindex, nofollow"
        /></Head>
        <aside class="sidebar">
            <a :href="navigation[0].url" class="brand"
                ><BrandLogo /><span
                    >CuePath<small>ADMINISTRATION</small></span
                ></a
            >
            <nav aria-label="Admin navigation">
                <Link
                    v-for="item in navigation"
                    :key="item.section"
                    :href="item.url"
                    :aria-current="
                        section === item.section ? 'page' : undefined
                    "
                    :class="{ selected: section === item.section }"
                    ><component :is="icons[item.section]" :size="19" />{{
                        item.label
                    }}</Link
                >
            </nav>
            <div class="sidebar-footer">
                <p><ShieldCheck :size="16" />{{ staffRole }}</p>
                <a :href="urls.studio"
                    >Open studio <ArrowUpRight :size="16"
                /></a>
                <form @submit.prevent="logout.post(urls.logout)">
                    <button :disabled="logout.processing">Sign out</button>
                </form>
            </div>
        </aside>
        <section class="shell-content" aria-labelledby="admin-title">
            <header>
                <div>
                    <p class="eyebrow">PLATFORM MANAGEMENT</p>
                    <h1 id="admin-title">{{ title }}</h1>
                </div>
                <div class="header-actions">
                    <span class="badge">{{ badge }}</span><AdminAppearance
                        v-model="theme"
                    />
                </div>
            </header>
            <slot />
        </section>
    </main>
</template>
<style scoped>
.admin-shell {
    --paper: #fff;
    --ink: #1a2039;
    --muted: #626b83;
    --line: #e1e4ee;
    --back: #f3f4fa;
    --sidebar: #fff;
    --sidebar-ink: #35405f;
    --selected-ink: #26370a;
    --selected-back: #eaf1d2;
    min-height: 100vh;
    background: var(--back);
    color: var(--ink);
    display: grid;
    grid-template-columns: 240px minmax(0, 1fr);
    font-family: "Plus Jakarta Sans", Arial, sans-serif;
}
.admin-shell.dark-mode {
    --paper: #1b223a;
    --ink: #f1f3ff;
    --muted: #b4bed6;
    --line: #343c58;
    --back: #11162a;
    --sidebar: #171d35;
    --sidebar-ink: #c2c9e3;
    --selected-ink: #e2f6a1;
    --selected-back: #d4ef5515;
}
a {
    color: inherit;
    text-decoration: none;
}
.admin-shell.aurora-mode {
    --paper: #f8fbff;
    --ink: #0f2b6a;
    --muted: #40577f;
    --line: #afbddc;
    --back: #eaf0f9;
    --sidebar: #dfe8f8;
    --sidebar-ink: #0f2b6a;
    --selected-ink: #172e5e;
    --selected-back: #d4e477;
}
.header-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 12px;
}

.sidebar {
    background: var(--sidebar);
    color: var(--sidebar-ink);
    border-right: 1px solid var(--line);
    padding: 32px 22px;
    display: flex;
    flex-direction: column;
    gap: 36px;
    min-height: 100vh;
}
.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    font:
        700 25px "CuePath Display",
        sans-serif;
}
.brand :deep(svg) {
    width: 40px;
    height: 40px;
}
.brand small {
    display: block;
    margin-top: 5px;
    font:
        700 9px Arial,
        sans-serif;
    letter-spacing: 0.16em;
    color: var(--sidebar-ink);
}
.sidebar nav {
    display: grid;
    gap: 6px;
}
.sidebar nav a {
    display: flex;
    gap: 12px;
    align-items: center;
    padding: 13px;
    border-radius: 10px;
    font-size: 13px;
    color: var(--sidebar-ink);
}
.sidebar nav a.selected {
    color: var(--selected-ink);
    background: var(--selected-back);
}
.sidebar-footer {
    margin-top: auto;
    font-size: 12px;
    display: grid;
    gap: 20px;
    color: var(--sidebar-ink);
}
.sidebar-footer p,
.sidebar-footer a {
    display: flex;
    align-items: center;
    gap: 8px;
}
.sidebar-footer p {
    text-transform: capitalize;
}
.sidebar-footer button {
    background: transparent;
    color: inherit;
    border: 1px solid #626b83;
    padding: var(--cuepath-button-padding, 8px 16px);
    border-radius: var(--cuepath-button-radius, 5px);
    cursor: pointer;
    font-size: var(--cuepath-button-font-size, 12px);
    font-weight: var(--cuepath-button-font-weight, 600);
    min-height: var(--cuepath-button-height, 36px);
    box-sizing: border-box;
}
.shell-content {
    padding: 48px clamp(20px, 4vw, 60px);
    width: 100%;
    max-width: 1600px;
    min-width: 0;
}
header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 28px;
}
.eyebrow {
    font-size: 10px;
    letter-spacing: 0.18em;
    font-weight: 800;
    color: var(--muted);
}
h1 {
    font:
        700 clamp(28px, 3vw, 40px)/1.25 "CuePath Display",
        sans-serif;
    margin: 10px 0 0;
}
.badge {
    border: 1px solid var(--line);
    border-radius: 30px;
    padding: 9px 12px;
    font-size: 11px;
    white-space: nowrap;
}
a:focus-visible,
button:focus-visible {
    outline: 3px solid #8b87ea;
    outline-offset: 3px;
}
@media (max-width: 1000px) {
    .admin-shell {
        grid-template-columns: 200px minmax(0, 1fr);
    }
    .sidebar {
        padding: 24px 14px;
    }
}
@media (max-width: 680px) {
    .admin-shell {
        display: block;
    }
    .sidebar {
        min-height: auto;
        padding: 20px;
        gap: 24px;
    }
    .sidebar nav {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 4px;
    }
    .sidebar-footer {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 18px;
    }
    .shell-content {
        padding: 28px 18px;
    }
    header {
        flex-wrap: wrap;
        align-items: flex-start;
    }
}

@media (pointer: coarse), (max-width: 600px) {
    .sidebar-footer button {
        min-height: var(--cuepath-button-touch-size, 44px);
        min-width: var(--cuepath-button-touch-size, 44px);
    }
}
</style>
