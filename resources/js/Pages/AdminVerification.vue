<script setup>
import { Head, useForm } from "@inertiajs/vue3";
import { computed, onMounted, onUnmounted, ref, watch } from "vue";
import BrandLogo from "../Components/BrandLogo.vue";
import AdminAppearance from "../Components/AdminAppearance.vue";
import { useAdminTheme } from "../lib/admin-theme";
const props = defineProps({
    email: String,
    status: String,
    urls: Object,
    cooldowns: Object,
});
const elapsed = ref(0);
let receivedAt = Date.now();
let timer;
watch(
    () => props.cooldowns,
    () => {
        receivedAt = Date.now();
        elapsed.value = 0;
    },
);
onMounted(() => {
    timer = window.setInterval(() => {
        elapsed.value = Math.floor((Date.now() - receivedAt) / 1000);
    }, 250);
});
onUnmounted(() => window.clearInterval(timer));
const sendWait = computed(() =>
    Math.max(0, (props.cooldowns?.send ?? 0) - elapsed.value),
);
const confirmWait = computed(() =>
    Math.max(0, (props.cooldowns?.confirm ?? 0) - elapsed.value),
);
function duration(seconds) {
    return (
        Math.floor(seconds / 60) + ":" + String(seconds % 60).padStart(2, "0")
    );
}
const send = useForm({});
const verify = useForm({ code: "" });
const logout = useForm({});
const theme = useAdminTheme();
</script>

<template>
    <main
        class="staff-verification"
        :class="{
            'dark-mode': theme === 'dark',
            'aurora-mode': theme === 'aurora',
        }"
    >
        <Head title="Verify staff access · CuePath"
            ><meta name="robots" content="noindex, nofollow"
        /></Head>
        <section aria-labelledby="staff-title">
            <div class="verification-brand">
                <BrandLogo /><AdminAppearance v-model="theme" />
            </div>
            <p class="eyebrow">CUEPATH ADMIN</p>
            <h1 id="staff-title">Verify your staff session</h1>
            <p>
                Request a code at <strong>{{ email }}</strong> to continue.
                Staff verification lasts for 8 hours.
            </p>
            <p v-if="status" role="status" class="notice">{{ status }}</p>
            <form @submit.prevent="!sendWait && send.post(urls.send)">
                <button
                    :disabled="send.processing || sendWait > 0"
                    class="secondary"
                >
                    {{
                        send.processing
                            ? "Sending…"
                            : sendWait
                              ? `Send again in ${duration(sendWait)}`
                              : "Send a new code"
                    }}
                </button>
            </form>
            <form
                @submit.prevent="
                    !confirmWait &&
                    verify.post(urls.verify, {
                        onSuccess: () => verify.reset(),
                    })
                "
            >
                <label for="staff-code">Six-digit verification code</label>
                <input
                    id="staff-code"
                    v-model="verify.code"
                    type="text"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    pattern="[0-9]{6}"
                    maxlength="6"
                    required
                    :aria-invalid="Boolean(verify.errors.code)"
                    aria-describedby="code-help"
                />
                <p
                    id="code-help"
                    :role="verify.errors.code ? 'alert' : undefined"
                >
                    {{
                        verify.errors.code ||
                        "Codes expire after 10 minutes. Requesting a new code replaces the previous one."
                    }}
                </p>
                <button :disabled="verify.processing || confirmWait > 0">
                    {{
                        verify.processing
                            ? "Verifying…"
                            : confirmWait
                              ? `Try again in ${duration(confirmWait)}`
                              : "Open admin"
                    }}
                </button>
            </form>
            <form @submit.prevent="logout.post(urls.logout)">
                <button class="secondary" :disabled="logout.processing">
                    Sign out
                </button>
            </form>
        </section>
    </main>
</template>

<style scoped>
.staff-verification {
    --paper: #fff;
    --ink: #171c35;
    --muted: #60667c;
    --back: #f0f1f8;
    min-height: 100vh;
    display: grid;
    place-items: center;
    padding: 24px;
    color: var(--ink);
    background: var(--back);
}
.staff-verification.dark-mode {
    --paper: #1c223b;
    --ink: #f4f5ff;
    --muted: #bfc4db;
    --back: #11162b;
}
.staff-verification.aurora-mode {
    --paper: #f8fbff;
    --ink: #0f2b6a;
    --muted: #40577f;
    --back: #eaf0f9;
}
.verification-brand {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}
section {
    width: min(100%, 480px);
    padding: 36px;
    border-radius: 24px;
    background: var(--paper);
    box-shadow: 0 16px 64px #10152c12;
}
section > :deep(svg) {
    width: 48px;
    height: 48px;
}
h1 {
    font-family: "CuePath Display", sans-serif;
    font-size: 30px;
    line-height: 1.25;
    margin: 12px 0;
}
p {
    color: var(--muted);
    line-height: 1.65;
    overflow-wrap: anywhere;
}
.eyebrow {
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.16em;
    margin-top: 24px;
}
form {
    margin-top: 20px;
}
label {
    display: block;
    font-weight: 700;
    margin-bottom: 8px;
}
input {
    width: 100%;
    padding: 12px;
    border: 1px solid #9ca3bb;
    border-radius: 10px;
    background: var(--paper);
    color: var(--ink);
    font-size: 24px;
    letter-spacing: 0.25em;
}
button {
    padding: var(--cuepath-button-padding, 8px 16px);
    border-radius: var(--cuepath-button-radius, 5px);
    border: 0;
    font-weight: var(--cuepath-button-font-weight-primary, 700);
    background: #d4ef55;
    color: #171c35;
    cursor: pointer;
    font-size: var(--cuepath-button-font-size, 12px);
    min-height: var(--cuepath-button-height, 36px);
    box-sizing: border-box;
}
button.secondary {
    background: transparent;
    color: var(--ink);
    border: 1px solid #9ca3bb;
}
button:disabled {
    opacity: 0.6;
    cursor: wait;
}
button:focus-visible,
input:focus-visible {
    outline: 3px solid #8b87ea;
    outline-offset: 3px;
}
.notice {
    padding: 12px;
    background: #8b87ea20;
    border-radius: 8px;
}

@media (pointer: coarse), (max-width: 600px) {
    button {
        min-height: var(--cuepath-button-touch-size, 44px);
        min-width: var(--cuepath-button-touch-size, 44px);
    }
}

form button[type="submit"],
form button:not([type]) {
    min-height: var(--cuepath-button-height-lg, 44px);
    padding: var(--cuepath-button-padding-lg, 10px 18px);
    font-size: var(--cuepath-button-font-size-lg, 14px);
}
</style>
