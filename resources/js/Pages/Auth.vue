<script setup>
import { computed, ref } from "vue";
import BrandLogo from "../Components/BrandLogo.vue";
import AuthProductStory from "../Components/AuthProductStory.vue";
import { useForm, Head, Link, router } from "@inertiajs/vue3";
import {
    ArrowRight,
    ArrowUpRight,
    Eye,
    EyeOff,
    Mail,
    CheckCircle2,
} from "lucide-vue-next";
const props = defineProps({
    authPresentation: { type: Object, default: () => ({ images: {} }) },
    presentationPreview: Boolean,
    backUrl: { type: String, default: "" },
    publicSiteUrl: { type: String, default: "/" },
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
    marketing_opt_in: false,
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
    if (props.presentationPreview) return;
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
    <main class="auth-layout customer-auth">
        <Head :title="`${heading[0]} · CuePath`"
            ><link rel="stylesheet" href="/marketing/fonts.css" /><link
                rel="preload"
                href="/fonts/cuepath-display-bold.woff2"
                as="font"
                type="font/woff2"
                crossorigin="anonymous"
        /></Head>
        <AuthProductStory :mode="mode" :presentation="authPresentation" />
        <section class="auth-panel" aria-labelledby="auth-heading">
            <div class="auth-panel-top">
                <a
                    class="customer-auth-brand"
                    :href="publicSiteUrl"
                    aria-label="CuePath"
                    ><BrandLogo /><span>CuePath</span></a
                >
                <a
                    class="auth-home-link"
                    :href="
                        presentationPreview && backUrl ? backUrl : publicSiteUrl
                    "
                    >{{
                        presentationPreview && backUrl
                            ? "Back to editor"
                            : "Back to home"
                    }}
                    <ArrowUpRight :size="14" aria-hidden="true"
                /></a>
            </div>
            <p
                v-if="presentationPreview"
                class="auth-preview-note"
                role="status"
            >
                Image preview — sign-in actions are disabled.
            </p>
            <div
                class="auth-form-area"
                :inert="presentationPreview"
                :aria-disabled="presentationPreview || undefined"
            >
                <form :class="`auth-form-${mode}`" @submit.prevent="submit">
                    <p class="auth-form-eyebrow">
                        {{
                            accountMode
                                ? mode === "register"
                                    ? "YOUR CUEPATH WORKSPACE"
                                    : "YOUR WORKSPACE AWAITS"
                                : ["forgot", "reset"].includes(mode)
                                  ? "ACCOUNT RECOVERY"
                                  : "YOUR CUEPATH WORKSPACE"
                        }}
                    </p>
                    <h1 id="auth-heading">{{ heading[0] }}</h1>
                    <p class="muted">{{ heading[1] }}</p>
                    <p v-if="status" role="status" class="auth-status">
                        <CheckCircle2 :size="18" aria-hidden="true" />{{
                            status
                        }}
                    </p>
                    <template v-if="accountMode && googleEnabled">
                        <a
                            :href="
                                presentationPreview ? undefined : '/auth/google'
                            "
                            class="auth-google"
                        >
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
                            :disabled="presentationPreview"
                            v-model="form.name"
                            required
                            maxlength="100"
                            autocomplete="name"
                            :aria-invalid="!!errors.name"
                    /></label>
                    <label
                        v-if="
                            ['login', 'register', 'forgot', 'reset'].includes(
                                mode,
                            )
                        "
                        >Email address<input
                            :disabled="presentationPreview"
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
                                :disabled="presentationPreview"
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
                                    mode === 'login'
                                        ? undefined
                                        : 'password-hint'
                                "
                            />
                            <button
                                type="button"
                                class="auth-password-toggle"
                                :aria-label="
                                    showPassword
                                        ? 'Hide password'
                                        : 'Show password'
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
                            :disabled="presentationPreview"
                            v-model="form.password_confirmation"
                            :type="showPassword ? 'text' : 'password'"
                            required
                            minlength="12"
                            autocomplete="new-password"
                            :aria-invalid="!!errors.password_confirmation"
                    /></label>
                    <label
                        v-if="mode === 'register'"
                        class="registration-preference"
                        style="
                            display: flex;
                            align-items: start;
                            gap: 10px;
                            font-weight: 400;
                        "
                        ><input
                            :disabled="presentationPreview"
                            v-model="form.marketing_opt_in"
                            type="checkbox"
                            style="
                                width: 16px;
                                min-height: 16px;
                                margin: 4px 0 0;
                            "
                        />Send me subscription follow-ups and product emails. I
                        can opt out at any time.</label
                    >
                    <p v-if="mode === 'login'" class="auth-recovery">
                        <Link href="/forgot-password">Forgot password?</Link>
                    </p>
                    <div v-if="mode === 'verify'" class="auth-email-note">
                        <Mail :size="24" aria-hidden="true" /><strong>{{
                            email
                        }}</strong>
                        <p>
                            Open the verification link in your inbox. If it
                            hasn’t arrived, check your spam folder or request
                            another email below.
                        </p>
                    </div>
                    <label v-if="mode === 'workspace'"
                        >Workspace name<input
                            :disabled="presentationPreview"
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
                        <p
                            v-for="(error, key) in errors"
                            :key="key"
                            class="error"
                        >
                            {{ error }}
                        </p>
                    </div>
                    <button
                        class="primary"
                        :disabled="form.processing || presentationPreview"
                    >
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
                        Already have an account?
                        <Link href="/login">Sign in</Link>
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
                            @click="
                                !presentationPreview && router.post('/logout')
                            "
                        >
                            Sign out
                        </button>
                    </p>
                </form>
            </div>
            <footer class="auth-footer">
                <span>From cue to screen.</span
                ><span>© {{ new Date().getFullYear() }} CuePath</span>
            </footer>
        </section>
    </main>
</template>
<style scoped>
.customer-auth {
    grid-template-columns: 54% 46%;
    align-items: start;
    background: var(--cuepath-surface-soft);
    font-family: Inter, Arial, sans-serif;
    min-height: 100dvh;
    color: var(--cuepath-ink);
}
.customer-auth .auth-panel {
    padding: 24px clamp(28px, 4.2vw, 70px) 20px;
    background: var(--cuepath-surface-soft);
    min-width: 0;
    min-height: 100dvh;
    display: flex;
    flex-direction: column;
    align-items: stretch;
    justify-content: space-between;
    gap: 12px;
}
.auth-panel-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    width: 100%;
}
.customer-auth-brand {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    font:
        700 27px/1.3 "CuePath Display",
        sans-serif;
    color: var(--cuepath-ink);
    text-decoration: none;
}
.customer-auth-brand :deep(.brand-logo) {
    --brand-logo-size: 35px;
}
.customer-auth .auth-home-link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 11px;
    color: var(--cuepath-ink-muted);
    white-space: nowrap;
    text-decoration: none;
}
.auth-form-area {
    width: 100%;
    max-width: 410px;
    margin: auto;
    padding-block: 8px;
    flex: none;
}
.customer-auth .auth-panel form {
    width: 100%;
    max-width: none;
}
.auth-form-eyebrow {
    font-size: 9px;
    font-weight: 600;
    letter-spacing: 0.13em;
    color: var(--cuepath-ink);
    margin: 0 0 10px;
}
.customer-auth .auth-panel h1 {
    font: var(--cuepath-weight-heading) var(--cuepath-type-form-title)/1.22
        var(--cuepath-font-display);
    letter-spacing: normal;
    margin: 0 0 10px;
}
.customer-auth .auth-panel .muted {
    font-size: 14px;
    line-height: 1.75;
    color: var(--cuepath-ink-muted);
    margin: 0 0 20px;
}
.customer-auth .auth-panel label {
    font-size: 12px;
    font-weight: 500;
    color: var(--cuepath-ink-muted);
    margin-bottom: 14px;
}
.customer-auth .auth-panel input {
    min-height: 46px;
    margin-top: 6px;
    padding: 10px 14px;
    font-size: 14px;
    line-height: 1.5;
    border: 1px solid var(--cuepath-border);
    border-radius: 8px;
    background: var(--cuepath-white);
    color: var(--cuepath-ink);
    transition: border-color 0.15s;
}
.customer-auth .auth-panel input:hover {
    border-color: var(--cuepath-border);
}
.customer-auth .auth-panel input:focus {
    outline: 2px solid var(--cuepath-focus-soft);
    border-color: var(--cuepath-navy);
}
.customer-auth .auth-panel input[aria-invalid="true"] {
    border-color: var(--cuepath-error);
}
.customer-auth .auth-panel .auth-google {
    font-size: var(--cuepath-button-font-size-lg);
    padding: var(--cuepath-button-padding-lg);
    min-height: var(--cuepath-button-height-lg);
    border: 1px solid var(--cuepath-border);
    border-radius: var(--cuepath-button-radius);
    margin: 0 0 16px;
    background: var(--cuepath-white);
    color: var(--cuepath-ink);
    font-weight: 600;
}
.customer-auth .auth-panel .auth-google:hover {
    background: var(--cuepath-surface-soft);
    border-color: var(--cuepath-border);
}
.customer-auth .auth-divider {
    font-size: 11px;
    color: var(--cuepath-ink-muted);
    margin-bottom: 18px;
    gap: 15px;
}
.customer-auth .auth-divider::before,
.customer-auth .auth-divider::after {
    background: var(--cuepath-border);
}
.customer-auth .auth-panel .primary {
    display: flex;
    align-items: center;
    width: 100%;
    min-height: var(--cuepath-button-height-lg);
    padding: var(--cuepath-button-padding-lg);
    border-radius: var(--cuepath-button-radius);
    background: var(--cuepath-lime);
    font:
        700 14px Inter,
        sans-serif;
    margin-top: 12px;
    justify-content: center;
    gap: var(--cuepath-button-gap);
    color: var(--cuepath-ink);
    border: 1px solid transparent;
}
.customer-auth .auth-panel .primary:hover:not(:disabled) {
    background: var(--cuepath-action-hover);
}
.customer-auth .auth-panel .primary:disabled {
    opacity: 0.65;
    cursor: wait;
}
.customer-auth .auth-panel .auth-recovery {
    margin: -3px 0 16px;
    font-size: 12px;
    text-align: right;
}
.customer-auth .auth-panel .auth-recovery a {
    color: var(--cuepath-ink-muted);
    text-decoration: none;
}
.customer-auth .auth-panel .auth-recovery a:hover {
    text-decoration: underline;
}
.customer-auth .auth-panel .auth-switch {
    font-size: 12px;
    color: var(--cuepath-ink-muted);
    margin-top: 16px;
    line-height: 1.8;
    text-align: center;
}
.customer-auth .auth-panel .auth-switch a {
    color: var(--cuepath-ink);
    font-weight: 600;
    text-decoration: underline;
    text-underline-offset: 4px;
}
.customer-auth .auth-panel .auth-password-toggle {
    color: var(--cuepath-ink-muted);
    right: 6px;
}
.customer-auth .auth-panel .auth-password-field input {
    padding-right: 46px;
}
.customer-auth .auth-panel small {
    font-size: 11px;
    line-height: 1.6;
    color: var(--cuepath-ink-muted);
}
.customer-auth .auth-panel .registration-preference {
    font-size: 11px;
    line-height: 1.7;
    color: var(--cuepath-ink-muted);
}
.customer-auth .auth-panel .registration-preference input {
    accent-color: var(--cuepath-ink);
}
.customer-auth .auth-panel .error {
    font-size: 12px;
    line-height: 1.65;
}
.customer-auth .auth-error-summary {
    border-left: 2px solid var(--cuepath-error);
    padding: 2px 0 2px 13px;
    margin-bottom: 14px;
}
.customer-auth .auth-panel .auth-status {
    font-size: 12px;
    line-height: 1.7;
    background: var(--cuepath-success-surface);
    border: 1px solid var(--cuepath-success-border);
    border-radius: 8px;
    color: var(--cuepath-ink);
    margin-bottom: 24px;
}
.customer-auth .auth-email-note {
    padding: 20px;
    border: 1px solid var(--cuepath-border);
    border-radius: 10px;
    background: var(--cuepath-white);
    overflow-wrap: anywhere;
}
.customer-auth .auth-panel :is(a, button):focus-visible {
    outline: 3px solid var(--cuepath-focus);
    outline-offset: 4px;
}
.auth-preview-note {
    margin: 0;
    padding: 10px 14px;
    border: 1px solid var(--cuepath-border);
    border-radius: 8px;
    font-size: 12px;
    line-height: 1.5;
}
.auth-footer {
    display: flex;
    justify-content: space-between;
    gap: 16px;
    font-size: 10px;
    color: var(--cuepath-ink-muted);
}
@media (min-width: 601px) {
    .auth-form-register {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
        column-gap: 14px;
    }
    .auth-form-register > * {
        grid-column: 1 / -1;
    }
    .auth-form-register > label:not(.registration-preference) {
        grid-column: auto;
    }
}
@media (max-width: 1100px) {
    .customer-auth {
        grid-template-columns: 52% 48%;
    }
    .customer-auth .auth-panel {
        padding-inline: 32px;
    }
    .customer-auth-brand {
        font-size: 24px;
    }
    .customer-auth .auth-home-link {
        font-size: 10px;
    }
    .auth-panel-top {
        gap: 12px;
    }
}
@media (max-width: 900px) {
    .customer-auth {
        display: block;
    }
    .customer-auth .auth-panel {
        padding: 24px 32px 20px;
    }
    .auth-panel-top,
    .auth-footer {
        max-width: 520px;
        margin-inline: auto;
    }
    .auth-form-area {
        margin-block: auto;
        max-width: 410px;
    }
    .customer-auth .auth-panel h1 {
        font-size: var(--cuepath-type-form-title);
    }
}
@media (max-width: 480px) {
    .customer-auth .auth-panel {
        padding: 20px 24px;
    }
    .auth-form-area {
        margin-block: auto;
    }
    .customer-auth .auth-panel h1 {
        font-size: var(--cuepath-type-form-title);
    }
    .customer-auth-brand {
        font-size: 25px;
    }
    .customer-auth-brand :deep(.brand-logo) {
        --brand-logo-size: 33px;
    }
    .customer-auth .auth-home-link {
        font-size: 10px;
    }
}
@media (max-width: 360px) {
    .customer-auth .auth-panel {
        padding-inline: 20px;
    }
    .customer-auth-brand {
        font-size: 23px;
    }
    .customer-auth .auth-panel h1 {
        font-size: var(--cuepath-type-form-title);
    }
}
</style>
