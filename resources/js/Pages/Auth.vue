<script setup>
import { computed, ref } from "vue";
import BrandLogo from "../Components/BrandLogo.vue";
import { useForm, Head, Link, router } from "@inertiajs/vue3";
import { ArrowRight, Eye, EyeOff, Mail, CheckCircle2 } from "lucide-vue-next";
const props = defineProps({
    mode: { type: String, default: "login" },
    errors: { type: Object, default: () => ({}) },
    googleEnabled: Boolean,
    status: String,
    email: { type: String, default: "" },
    token: { type: String, default: "" },
});
const showPassword = ref(false);
const form = useForm({
    name: "",
    email: props.email,
    password: "",
    password_confirmation: "",
    token: props.token,
    workspace_name: "",
});
const headings = {
    login: ["Welcome back", "Sign in to prepare your next moment."],
    register: [
        "Create your account",
        "Your content. Your workspace. Ready to go live.",
    ],
    forgot: [
        "Forgot your password?",
        "Enter your email and we’ll send you a reset link.",
    ],
    reset: [
        "Choose a new password",
        "Use a strong password to protect your workspace.",
    ],
    verify: [
        "Check your email",
        "Verify your email address to continue to your workspace.",
    ],
    workspace: [
        "Name your workspace",
        "Use your church, organisation or team name. You can invite your team from the studio.",
    ],
};
const heading = computed(() => headings[props.mode] ?? headings.login);
const errors = computed(() => ({ ...props.errors, ...form.errors }));
const accountMode = computed(() => ["login", "register"].includes(props.mode));
const hasPassword = computed(() =>
    ["login", "register", "reset"].includes(props.mode),
);
const submit = () => {
    const endpoint = {
        login: "/login",
        register: "/register",
        forgot: "/forgot-password",
        reset: "/reset-password",
        verify: "/email/verification-notification",
        workspace: "/onboarding",
    }[props.mode];
    form.post(endpoint, {
        onFinish: () => form.reset("password", "password_confirmation"),
    });
};
const labels = {
    login: "Sign in",
    register: "Create account",
    forgot: "Send reset link",
    reset: "Reset password",
    verify: "Resend verification email",
    workspace: "Open my studio",
};
</script>
<template>
    <main class="auth-layout">
        <Head :title="`${heading[0]} · CuePath`" />
        <section class="auth-story" aria-label="About CuePath">
            <div class="auth-brand"><BrandLogo /><span>CuePath</span></div>
            <div>
                <p class="eyebrow">FROM CUE TO SCREEN.</p>
                <h1>Your message.<br />Your colours.<br /><em>Live.</em></h1>
                <p>
                    Prepare with care. Preview with confidence.<br />Bring every
                    word to the screen.
                </p>
            </div>
            <footer>CuePath by Borderline Tech</footer>
        </section>
        <section class="auth-panel" aria-labelledby="auth-heading">
            <form @submit.prevent="submit">
                <p class="eyebrow">YOUR BROADCAST STARTS HERE</p>
                <h2 id="auth-heading">{{ heading[0] }}</h2>
                <p class="muted">{{ heading[1] }}</p>
                <p v-if="status" role="status" class="auth-status">
                    <CheckCircle2 :size="18" aria-hidden="true" />{{ status }}
                </p>
                <template v-if="accountMode && googleEnabled">
                    <a href="/auth/google" class="auth-google">
                        <svg
                            width="20"
                            height="20"
                            viewBox="0 0 48 48"
                            aria-hidden="true"
                        >
                            <path
                                fill="#4285F4"
                                d="M43.6 24.5c0-1.5-.1-3-.4-4.5H24v8.5h11a9.4 9.4 0 0 1-4.1 6.2v5.1h6.6c3.8-3.5 6.1-8.7 6.1-15.3Z"
                            />
                            <path
                                fill="#34A853"
                                d="M24 44c5.5 0 10.1-1.8 13.5-4.9l-6.6-5.1c-1.8 1.2-4.1 2-6.9 2-5.3 0-9.8-3.6-11.4-8.4H5.8v5.3A20.4 20.4 0 0 0 24 44Z"
                            />
                            <path
                                fill="#FBBC05"
                                d="M12.6 27.6a12 12 0 0 1 0-7.2v-5.3H5.8a20 20 0 0 0 0 17.8l6.8-5.3Z"
                            />
                            <path
                                fill="#EA4335"
                                d="M24 12c3 0 5.6 1 7.7 3l5.8-5.8A19.3 19.3 0 0 0 24 4 20.4 20.4 0 0 0 5.8 15.1l6.8 5.3A12 12 0 0 1 24 12Z"
                            />
                        </svg>
                        Continue with Google
                    </a>
                    <div class="auth-divider">
                        <span>or continue with email</span>
                    </div>
                </template>
                <label v-if="mode === 'register'"
                    >Your name<input
                        v-model="form.name"
                        required
                        maxlength="100"
                        autocomplete="name"
                        :aria-invalid="!!errors.name"
                /></label>
                <label
                    v-if="
                        ['login', 'register', 'forgot', 'reset'].includes(mode)
                    "
                    >Email address<input
                        v-model="form.email"
                        type="email"
                        required
                        maxlength="255"
                        autocomplete="email"
                        :aria-invalid="!!errors.email"
                /></label>
                <label v-if="hasPassword"
                    >Password
                    <span class="auth-password-field">
                        <input
                            v-model="form.password"
                            aria-label="Password"
                            :type="showPassword ? 'text' : 'password'"
                            required
                            :minlength="mode === 'login' ? undefined : 12"
                            :autocomplete="
                                mode === 'login'
                                    ? 'current-password'
                                    : 'new-password'
                            "
                            :aria-invalid="!!errors.password"
                            :aria-describedby="
                                mode === 'login' ? undefined : 'password-hint'
                            "
                        />
                        <button
                            type="button"
                            class="auth-password-toggle"
                            :aria-label="
                                showPassword ? 'Hide password' : 'Show password'
                            "
                            :aria-pressed="showPassword"
                            @click="showPassword = !showPassword"
                        >
                            <component
                                :is="showPassword ? EyeOff : Eye"
                                :size="18"
                                aria-hidden="true"
                            />
                        </button>
                    </span>
                    <small v-if="mode !== 'login'" id="password-hint"
                        >Use at least 12 characters.</small
                    >
                </label>
                <label v-if="['register', 'reset'].includes(mode)"
                    >Confirm password<input
                        v-model="form.password_confirmation"
                        :type="showPassword ? 'text' : 'password'"
                        required
                        minlength="12"
                        autocomplete="new-password"
                        :aria-invalid="!!errors.password_confirmation"
                /></label>
                <p v-if="mode === 'login'" class="auth-recovery">
                    <Link href="/forgot-password">Forgot password?</Link>
                </p>
                <div v-if="mode === 'verify'" class="auth-email-note">
                    <Mail :size="24" aria-hidden="true" /><strong>{{
                        email
                    }}</strong>
                    <p>
                        Open the verification link in your inbox. If it hasn’t
                        arrived, check your spam folder or request another email
                        below.
                    </p>
                </div>
                <label v-if="mode === 'workspace'"
                    >Workspace name<input
                        v-model="form.workspace_name"
                        required
                        maxlength="100"
                        autocomplete="organization"
                        placeholder="e.g. CuePath"
                        :aria-invalid="!!errors.workspace_name"
                /></label>
                <div
                    v-if="Object.keys(errors).length"
                    role="alert"
                    class="auth-error-summary"
                >
                    <p v-for="(error, key) in errors" :key="key" class="error">
                        {{ error }}
                    </p>
                </div>
                <button class="primary" :disabled="form.processing">
                    {{ form.processing ? "Please wait…" : labels[mode]
                    }}<ArrowRight
                        v-if="!form.processing"
                        :size="18"
                        aria-hidden="true"
                    />
                </button>
                <p v-if="mode === 'login'" class="auth-switch">
                    New to CuePath?
                    <Link href="/register">Create an account</Link>
                </p>
                <p v-else-if="mode === 'register'" class="auth-switch">
                    Already have an account? <Link href="/login">Sign in</Link>
                </p>
                <p
                    v-else-if="['forgot', 'reset'].includes(mode)"
                    class="auth-switch"
                >
                    <Link href="/login">Back to sign in</Link>
                </p>
                <p v-else class="auth-switch">
                    <button
                        type="button"
                        class="auth-signout"
                        @click="router.post('/logout')"
                    >
                        Sign out
                    </button>
                </p>
            </form>
        </section>
    </main>
</template>
