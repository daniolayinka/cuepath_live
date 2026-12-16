<script setup>
import { computed } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import ConnectShell from "../Components/ConnectShell.vue";
const props = defineProps({
    mode: { type: String, default: "login" },
    email: String,
    token: String,
    status: String,
});
const form = useForm({
    name: "",
    email: props.email || "",
    password: "",
    password_confirmation: "",
    token: props.token || "",
});
const headings = {
    login: [
        "Welcome to your Community",
        "Sign in to join your Communities and Meetings.",
    ],
    register: [
        "Find your place. Join in.",
        "Create your account to become a Community member.",
    ],
    verify: [
        "Check your email",
        "Verify your email address to continue to your Community.",
    ],
    forgot: [
        "Reset your password",
        "We will send a reset link to your account email.",
    ],
    reset: [
        "Choose a new password",
        "Your password is shared across CuePath Studio and Connect.",
    ],
};
const heading = computed(() => headings[props.mode] || headings.login);
function submit() {
    form.post(
        {
            login: "/connect/login",
            register: "/connect/register",
            verify: "/connect/email/verification-notification",
            forgot: "/connect/forgot-password",
            reset: "/connect/reset-password",
        }[props.mode],
        { onFinish: () => form.reset("password", "password_confirmation") },
    );
}
</script>
<template>
    <ConnectShell :title="heading[0]">
        <div class="connect-auth">
            <section class="connect-auth-story">
                <p class="connect-eyebrow">Your Community, connected</p>
                <h1>Be part of<br />the moment.</h1>
                <p class="connect-muted">
                    Watch together. Raise your hand. Share your voice when it’s
                    your turn.
                </p>
                <p class="connect-muted">
                    One account for CuePath. Your Communities and Meetings have
                    their own space.
                </p>
            </section>
            <section class="connect-card">
                <h2>{{ heading[0] }}</h2>
                <p class="connect-muted">{{ heading[1] }}</p>
                <p v-if="status" class="connect-alert success" role="status">
                    {{ status }}
                </p>
                <form @submit.prevent="submit">
                    <label v-if="mode === 'register'" class="connect-field"
                        >Your name<input
                            v-model="form.name"
                            required
                            maxlength="100"
                            autocomplete="name"
                        /><small v-if="form.errors.name">{{
                            form.errors.name
                        }}</small></label
                    >
                    <label v-if="mode !== 'verify'" class="connect-field"
                        >Email address<input
                            v-model="form.email"
                            type="email"
                            required
                            autocomplete="email"
                        /><small v-if="form.errors.email">{{
                            form.errors.email
                        }}</small></label
                    >
                    <p v-else class="connect-muted">{{ email }}</p>
                    <label
                        v-if="['login', 'register', 'reset'].includes(mode)"
                        class="connect-field"
                        >Password<input
                            v-model="form.password"
                            type="password"
                            required
                            :minlength="mode === 'login' ? undefined : 12"
                            :autocomplete="
                                mode === 'login'
                                    ? 'current-password'
                                    : 'new-password'
                            "
                        /><small v-if="form.errors.password">{{
                            form.errors.password
                        }}</small></label
                    >
                    <label
                        v-if="['register', 'reset'].includes(mode)"
                        class="connect-field"
                        >Confirm password<input
                            v-model="form.password_confirmation"
                            type="password"
                            required
                            autocomplete="new-password"
                    /></label>
                    <button
                        class="connect-button primary"
                        :disabled="form.processing"
                        style="width: 100%"
                    >
                        {{
                            form.processing
                                ? "Please wait…"
                                : {
                                      login: "Sign in",
                                      register: "Create account",
                                      verify: "Resend verification email",
                                      forgot: "Send reset link",
                                      reset: "Save password",
                                  }[mode]
                        }}
                    </button>
                </form>
                <div class="connect-auth-links">
                    <Link
                        :href="
                            mode === 'login'
                                ? '/connect/register'
                                : '/connect/login'
                        "
                        >{{
                            mode === "login"
                                ? "Create an account"
                                : "Back to sign in"
                        }}</Link
                    ><Link
                        v-if="mode === 'login'"
                        href="/connect/forgot-password"
                        >Forgot password?</Link
                    >
                </div>
            </section>
        </div>
    </ConnectShell>
</template>
