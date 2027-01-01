<script setup>
import { Head, Link, useForm } from "@inertiajs/vue3";
import BrandLogo from "../Components/BrandLogo.vue";
defineProps({
    role: String,
    canAccept: Boolean,
    signedIn: Boolean,
    matchingAccount: Boolean,
    actionUrl: String,
    loginUrl: String,
    registerUrl: String,
    verificationUrl: String,
});
const form = useForm({});
</script>
<template>
    <main class="auth-panel">
        <Head title="CuePath staff invitation"
            ><meta name="robots" content="noindex, nofollow" /><meta
                name="referrer"
                content="no-referrer"
        /></Head>
        <section>
            <BrandLogo />
            <h1>Staff invitation</h1>
            <p>You’ve been invited to join CuePath as {{ role }}.</p>
            <form v-if="canAccept" @submit.prevent="form.post(actionUrl)">
                <button class="primary" :disabled="form.processing">
                    Accept staff role
                </button>
            </form>
            <template v-else-if="!signedIn"
                ><p>
                    Create an account or sign in using your invited email
                    address. After verifying your address, reopen the invitation
                    to accept.
                </p>
                <Link :href="registerUrl">Create account</Link> ·
                <Link :href="loginUrl">Sign in</Link></template
            >
            <template v-else-if="matchingAccount"
                ><p>Verify your email address, then reopen the invitation.</p>
                <Link :href="verificationUrl">Verify email</Link></template
            >
            <p v-else>
                Open this invitation while signed in with the invited email
                address.
            </p>
        </section>
    </main>
</template>
<style scoped>
main {
    min-height: 100svh;
    display: grid;
    place-items: center;
    padding: 24px;
}
section {
    max-width: 32rem;
}
section :deep(svg) {
    max-width: 120px;
}
button {
    font: inherit;
    padding: 10px 18px;
    border-radius: 5px;
}
</style>
