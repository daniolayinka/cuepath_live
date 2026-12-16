<script setup>
import { Head, Link, usePage, router } from "@inertiajs/vue3";
import BrandLogo from "./BrandLogo.vue";
import "../../css/connect.css";
defineProps({
    title: { type: String, default: "Connect" },
    management: Boolean,
});
const page = usePage();
</script>
<template>
    <div class="connect-app">
        <Head :title="`${title} · CuePath Connect`" />
        <header class="connect-header">
            <Link
                :href="management ? '/studio/connect' : '/connect'"
                class="connect-brand"
                ><BrandLogo /><span
                    >CuePath <strong>Connect</strong></span
                ></Link
            >
            <nav aria-label="Connect navigation">
                <Link v-if="management" href="/">Open studio</Link>
                <Link v-if="management" href="/connect">Community</Link>
                <span v-if="page.props.user" class="connect-account">{{
                    page.props.user.name
                }}</span>
                <button
                    v-if="page.props.user"
                    class="connect-link"
                    @click="router.post('/connect/logout')"
                >
                    Sign out
                </button>
                <Link v-else href="/connect/login">Sign in</Link>
            </nav>
        </header>
        <main class="connect-main"><slot /></main>
        <footer class="connect-footer">
            CuePath Connect · A shared experience, wherever you are.
        </footer>
    </div>
</template>
