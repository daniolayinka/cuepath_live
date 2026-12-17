<script setup>
import { Head, useForm } from "@inertiajs/vue3";
import BrandLogo from "../Components/BrandLogo.vue";
import AdminAppearance from "../Components/AdminAppearance.vue";
import { useAdminTheme } from "../lib/admin-theme";
defineProps({ email: String, urls: Object });
const logout = useForm({});
const theme = useAdminTheme();
</script>
<template>
    <main
        class="admin-access"
        :class="{
            'dark-mode': theme === 'dark',
            'aurora-mode': theme === 'aurora',
        }"
    >
        <Head title="Staff sign-in required · CuePath"
            ><meta name="robots" content="noindex, nofollow"
        /></Head>
        <section aria-labelledby="access-title">
            <div class="brand-row">
                <BrandLogo /><AdminAppearance v-model="theme" />
            </div>
            <p class="eyebrow">CUEPATH ADMIN</p>
            <h1 id="access-title">Sign in with a staff account</h1>
            <p>
                You are currently signed in as <strong>{{ email }}</strong>.
                This account does not have access to platform administration.
            </p>
            <p>
                Use your administrator, support, editor or publisher account to
                continue. Signing out here will end the current browser session.
            </p>
            <form @submit.prevent="logout.post(urls.logout)">
                <button :disabled="logout.processing">
                    Sign out and switch account
                </button>
            </form>
            <a :href="urls.studio">Return to studio</a>
        </section>
    </main>
</template>
<style scoped>
.admin-access {
    --paper: #fff;
    --ink: #171c35;
    --muted: #60667c;
    --line: #dce1ed;
    --back: #f0f1f8;
    min-height: 100vh;
    display: grid;
    place-items: center;
    padding: 24px;
    background: var(--back);
    color: var(--ink);
}
.admin-access.dark-mode {
    --paper: #1c223b;
    --ink: #f4f5ff;
    --muted: #bfc4db;
    --line: #343c58;
    --back: #11162b;
}
.admin-access.aurora-mode {
    --paper: #f8fbff;
    --ink: #0f2b6a;
    --muted: #40577f;
    --line: #afbddc;
    --back: #eaf0f9;
}
section {
    width: min(100%, 520px);
    padding: 36px;
    border-radius: 24px;
    background: var(--paper);
    box-shadow: 0 16px 64px #10152c12;
}
.brand-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}
h1 {
    font:
        700 30px/1.25 "CuePath Display",
        sans-serif;
    margin: 12px 0;
}
p {
    color: var(--muted);
    line-height: 1.75;
    overflow-wrap: anywhere;
}
.eyebrow {
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.16em;
    margin-top: 28px;
}
button {
    width: 100%;
    padding: var(--cuepath-button-padding-lg, 10px 18px);
    margin: 12px 0 22px;
    border: 0;
    border-radius: var(--cuepath-button-radius, 5px);
    background: #d4ef55;
    color: #171c35;
    font-weight: var(--cuepath-button-font-weight-primary, 700);
    cursor: pointer;
    font-size: var(--cuepath-button-font-size-lg, 14px);
    min-height: var(--cuepath-button-height-lg, 44px);
    box-sizing: border-box;
}
button:disabled {
    opacity: 0.6;
    cursor: wait;
}
a {
    color: var(--ink);
    font-size: 13px;
}
a:focus-visible,
button:focus-visible {
    outline: 3px solid #8b87ea;
    outline-offset: 3px;
}
@media (max-width: 480px) {
    section {
        padding: 24px;
    }
    h1 {
        font-size: 26px;
    }
}

@media (pointer: coarse), (max-width: 600px) {
    button {
        min-height: var(--cuepath-button-touch-size, 44px);
        min-width: var(--cuepath-button-touch-size, 44px);
    }
}
</style>
