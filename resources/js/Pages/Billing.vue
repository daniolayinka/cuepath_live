<script setup>
import { computed } from "vue";
import { Head, Link, useForm } from "@inertiajs/vue3";
import { Check, ArrowLeft, CreditCard } from "lucide-vue-next";
import BrandLogo from "../Components/BrandLogo.vue";
import PublicSeo from "../Components/PublicSeo.vue";
import ManagedFaqs from "../Components/ManagedFaqs.vue";
import { readBrowserValue } from "../lib/browser-storage";
const props = defineProps({
    appUrl: { type: String, default: "" },
    seo: Object,
    faqs: { type: Array, default: () => [] },
    plan: Object,
    planCatalog: { type: Array, default: () => [] },
    payments: Array,
    checkoutReady: Boolean,
    status: String,
    testCheckout: Object,
    authenticated: { type: Boolean, default: true },
});
const form = useForm({
    interval: "monthly",
    plan_slug: props.plan.plan_slug || "paid",
});
const featureNames = {
    song: "Songs and slide controls",
    branding: "Workspace branding",
    lower_third: "Speaker names and lower thirds",
    excerpt: "Quotes and excerpts",
    ticker: "Scrolling announcements",
    video: "Videos and images",
    file: "Document presentation",
    transcribe: "Live transcription",
    bible: "Public-domain Bible editions when enabled",
    team: "Shared workspace and team",
    companion: "Mobile companion",
};
const selectedPlan = computed(
    () =>
        props.planCatalog.find((plan) => plan.slug === form.plan_slug) ||
        props.planCatalog[0],
);
const testForm = useForm({ interval: "test" });
const theme = readBrowserValue("cuepath-theme", "-theme");
const money = (amount) =>
    new Intl.NumberFormat("en-NG", {
        style: "currency",
        currency: "NGN",
        maximumFractionDigits: 0,
    }).format(amount / 100);
const gb = (bytes) => (bytes / 1000000000).toFixed(2);
const date = (value) =>
    value
        ? new Date(value).toLocaleDateString(undefined, {
              year: "numeric",
              month: "short",
              day: "numeric",
          })
        : "—";
const selectedPrice = computed(
    () =>
        selectedPlan.value?.[
            form.interval === "annual" ? "annual_amount" : "monthly_amount"
        ] ?? props.plan.prices[form.interval],
);
function checkout() {
    form.post("/billing/checkout");
}
</script>
<template>
    <main
        class="billing-page"
        :class="{
            'dark-mode': theme === 'dark',
            'aurora-mode': theme === 'aurora',
        }"
    >
        <PublicSeo v-if="seo" :seo="seo" /><Head
            v-else
            title="Plan and billing · CuePath"
        />
        <Head><link rel="stylesheet" href="/marketing/fonts.css" /></Head>
        <header class="billing-header">
            <a href="/" class="billing-brand"
                ><BrandLogo /><strong>CuePath</strong></a
            ><a
                :href="authenticated ? '/' : appUrl + '/login'"
                class="billing-back"
                ><ArrowLeft :size="18" />{{
                    authenticated ? "Back to studio" : "Sign in"
                }}</a
            >
        </header>
        <section class="billing-main" aria-labelledby="billing-title">
            <p class="billing-eyebrow">YOUR WORKSPACE</p>
            <h1 id="billing-title">
                {{
                    authenticated
                        ? "Plan and billing"
                        : "Simple plans for your next event"
                }}
            </h1>
            <p class="billing-intro">
                {{
                    plan.plan === "paid"
                        ? "Your workspace is on CuePath Paid."
                        : "Songs are free. Unlock the full studio with CuePath Paid."
                }}
            </p>
            <p v-if="status" role="status" class="billing-notice">
                {{ status }}
            </p>
            <p v-if="authenticated && !plan.is_owner" class="billing-notice">
                Your workspace owner manages the plan and payments.
            </p>
            <div class="billing-grid">
                <article class="billing-card">
                    <h2>Free</h2>
                    <p class="billing-price">₦0</p>
                    <p>Your personal song presentation library.</p>
                    <ul>
                        <li>
                            <Check :size="17" />Create, import and present songs
                        </li>
                        <li>
                            <Check :size="17" />Song design and slide controls
                        </li>
                        <li>
                            <Check :size="17" />OBS and projector output for
                            songs
                        </li>
                    </ul>
                    <p class="billing-note">
                        Other sections remain visible so you can explore what
                        Paid offers.
                    </p>
                    <span
                        v-if="authenticated && plan.plan === 'free'"
                        class="billing-current"
                        >Your current plan</span
                    >
                    <a
                        v-if="!authenticated"
                        :href="appUrl + '/register'"
                        class="billing-free-start"
                        >Create free account</a
                    >
                </article>
                <article class="billing-card billing-paid">
                    <div class="billing-card-heading">
                        <h2>{{ selectedPlan?.name || "CuePath Paid" }}</h2>
                        <span
                            v-if="plan.plan === 'paid'"
                            class="billing-current"
                            >Current plan</span
                        >
                    </div>
                    <form @submit.prevent="checkout">
                        <label
                            v-if="planCatalog.length > 1"
                            class="billing-note"
                            >Choose a plan<select
                                v-model="form.plan_slug"
                                style="
                                    display: block;
                                    width: 100%;
                                    padding: 10px;
                                    margin: 12px 0;
                                    border: 1px solid #8990aa;
                                    background: transparent;
                                    color: inherit;
                                    border-radius: 8px;
                                "
                            >
                                <option
                                    v-for="item in planCatalog"
                                    :key="item.slug"
                                    :value="item.slug"
                                >
                                    {{ item.name }}
                                </option>
                            </select></label
                        >
                        <fieldset
                            class="billing-interval"
                            :disabled="form.processing"
                        >
                            <legend class="sr-only">Billing period</legend>
                            <label
                                ><input
                                    v-model="form.interval"
                                    type="radio"
                                    value="monthly"
                                />Monthly</label
                            ><label
                                ><input
                                    v-model="form.interval"
                                    type="radio"
                                    value="annual"
                                />Annual</label
                            >
                        </fieldset>
                        <p class="billing-price">
                            {{ money(selectedPrice)
                            }}<small
                                >/
                                {{
                                    form.interval === "annual"
                                        ? "year"
                                        : "month"
                                }}</small
                            >
                        </p>
                        <ul>
                            <li
                                v-for="feature in selectedPlan?.features || []"
                                :key="feature"
                            >
                                <Check :size="17" />{{ featureNames[feature] }}
                            </li>
                            <li>
                                <Check :size="17" />{{
                                    gb(selectedPlan?.storage_bytes || 0)
                                }}
                                GB shared media storage
                            </li>
                            <li v-if="selectedPlan?.features.includes('team')">
                                <Check :size="17" />Owner plus
                                {{ selectedPlan.additional_members }} team
                                members
                            </li>
                        </ul>
                        <p v-if="plan.complimentary_until" class="billing-note">
                            Complimentary access through
                            {{ date(plan.complimentary_until) }}. This is
                            separate from payment receipts.
                        </p>
                        <p v-if="plan.paid_until" class="billing-note">
                            {{
                                plan.plan === "paid"
                                    ? "Paid through"
                                    : "Previous access ended"
                            }}
                            {{ date(plan.paid_until) }}.
                        </p>
                        <p class="billing-note">
                            Pay for one period at a time. No automatic card
                            charges. Renewing early adds time to your current
                            access.
                        </p>
                        <p
                            v-for="(error, key) in form.errors"
                            :key="key"
                            class="billing-error"
                            role="alert"
                        >
                            {{ error }}
                        </p>
                        <a
                            v-if="!authenticated"
                            :href="appUrl + '/register'"
                            class="billing-pay"
                            >Create an account</a
                        >
                        <button
                            v-if="authenticated && plan.is_owner"
                            class="billing-pay"
                            :disabled="
                                !checkoutReady ||
                                form.processing ||
                                !planCatalog.length
                            "
                        >
                            <CreditCard :size="18" />{{
                                form.processing
                                    ? "Opening checkout…"
                                    : plan.plan === "paid"
                                      ? "Renew with Squad"
                                      : "Upgrade with Squad"
                            }}
                        </button>
                        <p
                            v-if="!checkoutReady && plan.is_owner"
                            class="billing-note"
                        >
                            Checkout is temporarily unavailable. Please try
                            again later.
                        </p>
                    </form>
                </article>
            </div>
            <section
                v-if="authenticated && testCheckout"
                class="billing-card billing-usage"
                aria-labelledby="test-checkout-title"
            >
                <h2 id="test-checkout-title">Private payment test</h2>
                <p>
                    {{ money(testCheckout.amount) }} ·
                    {{ testCheckout.days }} day of Paid access · One-time
                    payment
                </p>
                <p class="billing-note">
                    Only your designated test account can use this checkout.
                    This is a real charge through Squad and uses the normal
                    payment verification and webhook flow.
                </p>
                <form @submit.prevent="testForm.post('/billing/checkout')">
                    <p
                        v-for="(error, key) in testForm.errors"
                        :key="key"
                        class="billing-error"
                        role="alert"
                    >
                        {{ error }}
                    </p>
                    <button
                        class="billing-pay"
                        :disabled="!checkoutReady || testForm.processing"
                    >
                        <CreditCard :size="18" />{{
                            testForm.processing
                                ? "Opening checkout…"
                                : "Open ₦500 test checkout"
                        }}
                    </button>
                </form>
            </section>
            <section
                v-if="plan.plan === 'paid'"
                class="billing-usage"
                aria-label="Workspace usage"
            >
                <h2>Workspace storage</h2>
                <progress
                    :value="plan.storage_used_bytes"
                    :max="plan.storage_limit_bytes"
                    :aria-label="`${gb(plan.storage_used_bytes)} GB used`"
                />
                <p>
                    {{ gb(plan.storage_used_bytes) }} GB of
                    {{ gb(plan.storage_limit_bytes) }} GB used, including
                    uploads in progress.
                </p>
            </section>
            <section
                v-if="plan.is_owner && payments.length"
                class="billing-history"
                aria-labelledby="history-title"
            >
                <h2 id="history-title">Payment history</h2>
                <div class="billing-table">
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Period</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Reference</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="payment in payments"
                                :key="payment.reference"
                            >
                                <td>
                                    {{
                                        date(
                                            payment.paid_at ||
                                                payment.created_at,
                                        )
                                    }}
                                </td>
                                <td>
                                    {{
                                        payment.interval === "test"
                                            ? "Test · 1 day"
                                            : payment.interval === "annual"
                                              ? "Annual"
                                              : "Monthly"
                                    }}
                                </td>
                                <td>{{ money(payment.amount) }}</td>
                                <td>
                                    {{
                                        payment.status === "paid"
                                            ? "Paid"
                                            : payment.status ===
                                                "initiation_failed"
                                              ? "Not started"
                                              : "Awaiting payment"
                                    }}
                                </td>
                                <td class="billing-reference">
                                    {{ payment.reference }}
                                </td>
                                <td>
                                    <a
                                        v-if="payment.status === 'pending'"
                                        :href="`/billing/return/${payment.reference}`"
                                        >Check payment</a
                                    ><span v-else>—</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </section>
        <p v-if="authenticated" style="text-align: center; padding: 25px">
            <Link href="/email-settings">Email preferences</Link>
        </p>
        <ManagedFaqs v-if="!authenticated" :faqs="faqs" />
    </main>
</template>
<style scoped>
.billing-page {
    --surface: #fff;
    --page: #ededf8;
    --ink: #10204d;
    --muted: #435388;
    --border: #8791c7;
    --action: #0f2b6a;
    --action-ink: #fff;
    min-height: 100dvh;
    background: var(--page);
    color: var(--ink);
}
.billing-page.dark-mode {
    --surface: #0e1f43;
    --page: #0a1632;
    --ink: #e9ecff;
    --muted: #b7c2e7;
    --border: #304b84;
    --action: #9db202;
    --action-ink: #10204d;
    color-scheme: dark;
}
.billing-page.aurora-mode {
    --page: #f3f5f8;
    --surface: #ffffff;
    --ink: #0f2b6a;
    --muted: #465878;
    --border: #b7bfd8;
    --action: #0f2b6a;
    --action-ink: #ffffff;
    color-scheme: light;
}
.billing-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    padding: 18px 5%;
    background: var(--surface);
    border-bottom: 1px solid var(--border);
}
.billing-brand,
.billing-back {
    display: flex;
    align-items: center;
    gap: 12px;
    color: var(--ink);
    text-decoration: none;
}
.billing-main {
    max-width: 1040px;
    margin: auto;
    padding: 45px 24px 70px;
}
.billing-main h1 {
    font-size: var(--cuepath-type-form-title);
    margin: 8px 0;
    letter-spacing: -1px;
}
.billing-main h2 {
    font-size: var(--cuepath-type-card-title);
    margin: 0 0 15px;
}
.billing-eyebrow {
    font-size: 11px;
    letter-spacing: 2px;
    font-weight: 700;
    color: var(--muted);
}
.billing-intro {
    color: var(--muted);
    margin-bottom: 30px;
}
.billing-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 24px;
}
.billing-card {
    padding: 28px;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: var(--surface);
}
.billing-paid {
    border: 2px solid #9db202;
}
.billing-card-heading {
    display: flex;
    align-items: start;
    justify-content: space-between;
    gap: 12px;
}
.billing-price {
    font-size: var(--cuepath-type-price);
    font-weight: 700;
    margin: 18px 0;
}
.billing-price small {
    font-size: 14px;
    color: var(--muted);
    font-weight: 400;
    margin-left: 8px;
}
.billing-card ul {
    list-style: none;
    padding: 0;
    display: grid;
    gap: 15px;
    font-size: 14px;
}
.billing-card li {
    display: flex;
    align-items: start;
    gap: 10px;
}
.billing-card li svg {
    color: var(--muted);
    flex: none;
}
.billing-note {
    font-size: 12px;
    line-height: 1.7;
    color: var(--muted);
}
.billing-current {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    background: #e8edc6;
    color: #354000;
    font-size: 12px;
    white-space: nowrap;
}
.billing-interval {
    display: flex;
    gap: 14px;
    flex-wrap: wrap;
    border: 0;
    padding: 0;
}
.billing-interval label {
    display: flex;
    align-items: center;
    gap: 7px;
    font-size: 13px;
    min-height: 36px;
    cursor: pointer;
}
.billing-interval input {
    accent-color: #0f2b6a;
}
.billing-pay {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: var(--cuepath-button-gap);
    width: 100%;
    min-height: var(--cuepath-button-height-lg);
    font-size: var(--cuepath-button-font-size-lg);
    padding: var(--cuepath-button-padding-lg);
    border: 0;
    border-radius: var(--cuepath-button-radius);
    background: var(--action);
    color: var(--action-ink);
    font-weight: var(--cuepath-button-font-weight-primary);
    cursor: pointer;
}
.billing-free-start {
    display: inline-flex;
    align-items: center;
    min-height: var(--cuepath-button-height-lg);
    margin-top: 16px;
    padding: var(--cuepath-button-padding-lg);
    border: 1px solid var(--border);
    border-radius: var(--cuepath-button-radius);
    color: var(--ink);
    text-decoration: none;
    font-weight: 600;
    font-size: var(--cuepath-button-font-size-lg);
}
.billing-pay:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}
.billing-notice {
    padding: 16px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 8px;
    line-height: 1.6;
}
.billing-error {
    color: #c33948;
    font-size: 13px;
}
.billing-usage,
.billing-history {
    padding: 26px;
    margin-top: 26px;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: var(--surface);
}
.billing-usage p {
    color: var(--muted);
    font-size: 13px;
}
.billing-usage progress {
    width: 100%;
    accent-color: #9db202;
}
.billing-table {
    overflow: auto;
}
table {
    width: 100%;
    border-collapse: collapse;
    text-align: left;
    font-size: 13px;
}
th,
td {
    padding: 13px 10px;
    border-bottom: 1px solid var(--border);
}
td {
    color: var(--muted);
}
.billing-reference {
    font-family: monospace;
    font-size: 11px;
    overflow-wrap: anywhere;
}
a {
    color: var(--ink);
}
button:focus-visible,
a:focus-visible,
input:focus-visible {
    outline: 3px solid #8791c7;
    outline-offset: 4px;
}
.sr-only {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    border: 0;
}
@media (max-width: 700px) {
    .billing-grid {
        grid-template-columns: 1fr;
    }
    .billing-main {
        padding: 30px 16px;
    }
    .billing-card {
        padding: 22px;
    }
    .billing-header {
        padding: 12px 16px;
    }
    .billing-back {
        font-size: 12px;
    }
}
</style>
