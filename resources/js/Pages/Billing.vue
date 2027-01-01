<script setup>
import StudioLiveFeatures from "../Components/StudioLiveFeatures.vue";
import PublicNavigation from "../Components/PublicNavigation.vue";
import StudioPlanBenefits from "../Components/StudioPlanBenefits.vue";
import { computed, nextTick, ref, watch } from "vue";
import { Head, Link, useForm } from "@inertiajs/vue3";
import { Check, ArrowLeft, CreditCard } from "lucide-vue-next";
import BrandLogo from "../Components/BrandLogo.vue";
import PublicSeo from "../Components/PublicSeo.vue";
import ManagedFaqs from "../Components/ManagedFaqs.vue";
import { readBrowserValue } from "../lib/browser-storage";
const props = defineProps({
    appUrl: { type: String, default: "" },
    seo: Object,
    studioTrialOffer: Object,
    faqs: { type: Array, default: () => [] },
    plan: Object,
    planCatalog: { type: Array, default: () => [] },
    account: Object,
    payments: Array,
    checkoutReady: Boolean,
    status: String,
    testCheckout: Object,
    autoRenewal: Object,
    authenticated: { type: Boolean, default: true },
});
const paymentSlug = computed(
    () => props.plan.payment_plan_slug ?? props.plan.plan_slug ?? "paid",
);
const form = useForm({
    interval: "monthly",
    plan_slug:
        props.planCatalog.find((item) => item.slug === paymentSlug.value)
            ?.slug ??
        props.planCatalog[0]?.slug ??
        "",
});
const selectedPlan = computed(
    () =>
        props.planCatalog.find((plan) => plan.slug === form.plan_slug) ||
        props.planCatalog[0],
);
const otherCheckoutErrors = computed(() =>
    Object.fromEntries(
        Object.entries(form.errors).filter(([key]) => key !== "stale_quote"),
    ),
);
const trialForm = useForm({});
const quoteNotice = ref(null);
const liveHeading = ref(null);
const trialHeading = ref(null);
function startTrial() {
    trialForm.post("/billing/trial", {
        preserveScroll: true,
        onSuccess: async () => {
            await nextTick();
            trialHeading.value?.focus();
        },
    });
}
const trialEnd = computed(() => {
    const endsAt = props.plan?.trial?.ends_at;
    return endsAt
        ? new Intl.DateTimeFormat(undefined, {
              dateStyle: "long",
              timeStyle: "long",
          }).format(new Date(endsAt))
        : "";
});
const liveForm = useForm({});
const includeLive = ref(null);
const catalogLive = computed(() =>
    selectedPlan.value?.features?.includes("video")
        ? selectedPlan.value.studio_live
        : null,
);
const workspaceCatalogPlan = computed(() =>
    props.planCatalog.find((item) => item.slug === props.plan.plan_slug),
);
const workspacePeriod = computed(() =>
    props.plan.interval === "annual" ? "annual" : "monthly",
);
const workspaceRate = computed(
    () =>
        props.plan.prices?.[workspacePeriod.value] ??
        workspaceCatalogPlan.value?.[workspacePeriod.value + "_amount"],
);
const workspaceName = computed(
    () => props.plan.plan_name || workspaceCatalogPlan.value?.name,
);
const paymentName = computed(
    () =>
        props.planCatalog.find((item) => item.slug === paymentSlug.value)
            ?.name ??
        (paymentSlug.value === props.plan.plan_slug
            ? workspaceName.value
            : paymentSlug.value),
);
const changingPlan = computed(
    () =>
        props.authenticated &&
        props.plan.payment_paid_until &&
        selectedPlan.value?.slug &&
        selectedPlan.value.slug !== paymentSlug.value,
);
const switchBlocked = computed(
    () =>
        selectedPlan.value &&
        Date.parse(props.plan.payment_paid_until) > Date.now() &&
        selectedPlan.value.slug !== paymentSlug.value,
);
const cameraAccess = computed(() => Boolean(props.plan.features?.live_inputs));
const periodKey = computed(() =>
    form.interval === "annual" ? "annual_amount" : "monthly_amount",
);
const liveAmount = computed(() => catalogLive.value?.[periodKey.value] ?? 0);
watch(
    [selectedPlan, periodKey, liveAmount, () => selectedPlan.value?.version],
    () => {
        includeLive.value = null;
    },
);
function toggleLive() {
    if (
        cameraAccess.value &&
        !window.confirm(
            "Remove Studio Live now? Camera inputs stop immediately. Saved cameras are kept. Any paid fee is not refunded.",
        )
    )
        return;
    liveForm
        .transform(() => ({ enabled: !cameraAccess.value }))
        .put("/billing/studio-live", {
            preserveScroll: true,
            onSuccess: async () => {
                await nextTick();
                liveHeading.value?.focus();
            },
        });
}
const autoRenew = ref(false);
const cancelRenewalForm = useForm({});
const confirmCancellation = ref(false);
const hasRenewal = computed(() => Boolean(props.autoRenewal && props.autoRenewal.status !== "cancelled"));
const renewalStatus = computed(() => ({
    pending: "Awaiting payment confirmation",
    active: "Active",
    cancellation_pending: "Cancellation pending",
    cancelled: "Cancelled",
    review_required: "Needs review",
    needs_review: "Needs review",
    failed: "Payment failed",
})[props.autoRenewal?.status] ?? "Needs review");
function cancelAutoRenewal() {
    cancelRenewalForm.delete("/billing/auto-renewal", {
        preserveScroll: true,
        onSuccess: () => { confirmCancellation.value = false; },
    });
}
const testForm = useForm({ interval: "test" });
const theme = readBrowserValue("cuepath-theme", "-theme");
const money = (amount) =>
    new Intl.NumberFormat("en-NG", {
        style: "currency",
        currency: "NGN",
        minimumFractionDigits: amount % 100 === 0 ? 0 : 2,
        maximumFractionDigits: 2,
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
const canEnroll = computed(() =>
    props.authenticated && props.plan.is_owner && props.checkoutReady &&
    !props.plan.complimentary_active && !hasRenewal.value &&
    selectedPlan.value?.public && !switchBlocked.value &&
    (liveAmount.value === 0 || includeLive.value !== null)
);
const recurringTotal = computed(() => selectedPrice.value + (includeLive.value ? liveAmount.value : 0));
watch([selectedPlan, periodKey, includeLive, recurringTotal, canEnroll, () => selectedPlan.value?.version], () => {
    autoRenew.value = false;
});
function checkout() {
    if (
        !selectedPlan.value ||
        switchBlocked.value ||
        (liveAmount.value > 0 && includeLive.value === null)
    )
        return;
    const consent = canEnroll.value && autoRenew.value
        ? { auto_renew: true, auto_renew_amount: recurringTotal.value }
        : {};
    form.transform((data) =>
        catalogLive.value &&
        (includeLive.value === true ||
            (liveAmount.value === 0 && cameraAccess.value))
            ? {
                  ...data,
                  ...consent,
                  plan_slug: selectedPlan.value.slug,
                  studio_live: true,
                  studio_live_amount: liveAmount.value,
                  plan_version: selectedPlan.value.version,
              }
            : {
                  ...data,
                  ...consent,
                  plan_slug: selectedPlan.value.slug,
                  studio_live: false,
                  plan_version: selectedPlan.value.version,
              },
    ).post("/billing/checkout", {
        preserveScroll: true,
        onError: async (errors) => {
            autoRenew.value = false;
            if (!errors.stale_quote) return;
            includeLive.value = null;
            form.plan_slug = selectedPlan.value?.slug ?? "";
            await nextTick();
            quoteNotice.value?.focus();
        },
    });
}
</script>
<template>
    <PublicNavigation v-if="!authenticated" />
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
        <header v-if="authenticated" class="billing-header">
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
                        ? "Your workspace has Studio access."
                        : "Bible presentation is free. Paid plans include Songs and other production tools."
                }}
            </p>
            <p v-if="status" role="status" class="billing-notice">
                {{ status }}
            </p>
            <p v-if="authenticated && !plan.is_owner" class="billing-notice">
                Your workspace owner manages the plan and payments.
            </p>
            <section
                v-if="authenticated"
                class="billing-card account-section"
                aria-labelledby="workspace-access"
            >
                <h2 id="workspace-access" ref="trialHeading" tabindex="-1">
                    Current workspace access
                </h2>
                <div v-if="account" class="billing-identity">
                    <p><strong>{{ account.name }}</strong> · {{ account.email }}</p>
                    <p>Workspace: {{ account.workspace || "Unnamed workspace" }} · {{ account.role }}</p>
                </div>
                <p>CuePath Studio Bible · Free</p>
                <p v-if="plan.plan === 'paid'">
                    Available today: {{ workspaceName }}.
                </p>
                <p v-if="plan.payment_paid_until">
                    <strong>{{ paymentName }}</strong> · Paid access
                    {{
                        Date.parse(plan.payment_paid_until) > Date.now()
                            ? "through"
                            : "ended"
                    }}
                    {{ date(plan.payment_paid_until) }}.
                </p>
                <p v-if="plan.complimentary_active">
                    Complimentary Studio access through
                    {{ date(plan.complimentary_until) }}. Studio Live, programme recording and streaming are included.
                </p>
                <template v-if="authenticated">
                    <form
                        v-if="plan.is_owner && plan.trial?.can_start"
                        @submit.prevent="startTrial"
                    >
                        <p>
                            Try CuePath Studio with your whole workspace for two
                            months. ₦0 due today. No card required. Starting a trial
                            keeps your current Studio Live selection. There is no automatic
                            charge. Bible stays free when your trial ends.
                        </p>
                        <button
                            type="submit"
                            class="billing-pay"
                            :disabled="trialForm.processing"
                        >
                            {{
                                trialForm.processing
                                    ? "Starting trial…"
                                    : "Start two-month trial"
                            }}
                        </button>
                        <p
                            v-for="(error, key) in trialForm.errors"
                            :key="key"
                            class="billing-error"
                            role="alert"
                        >
                            {{ error }}
                        </p>
                    </form>
                    <p v-else-if="trialEnd" class="billing-note">
                        {{
                            plan.trial.active
                                ? "Your workspace’s Studio trial ends"
                                : "Your workspace’s Studio trial ended"
                        }}
                        <time :datetime="plan.trial.ends_at">{{
                            trialEnd
                        }}</time>.
                    </p>
                </template>
            </section>
            <section
                v-if="authenticated && !plan.complimentary_active"
                class="billing-card account-section"
                id="studio-live"
                aria-labelledby="manage-live"
            >
                <h2 id="manage-live" ref="liveHeading" tabindex="-1">
                    Manage Studio Live
                </h2>
                <p>
                    Studio Live connects incoming cameras. Microphone
                    transcription and the private OBS output link are included
                    in Studio.
                </p>
                <StudioLiveFeatures />
                <div
                    v-if="
                        authenticated &&
                        plan.studio_live?.can_manage &&
                        plan.is_owner &&
                        ((plan.studio_live.beta &&
                            !plan.studio_live.monthly_amount &&
                            !plan.studio_live.annual_amount) ||
                            cameraAccess)
                    "
                    class="live-details live-management"
                >
                    <p v-if="plan.studio_live.beta">
                        Optional add-on · ₦0 · Beta Features
                    </p>
                    <p v-if="plan.studio_live.beta">
                        ₦0 due today.<span v-if="workspaceRate != null">
                            {{
                                workspacePeriod === "annual"
                                    ? "Annual"
                                    : "Monthly"
                            }}
                            rate: {{ workspaceName }}
                            {{ money(workspaceRate) }} + Studio Live ₦0 =
                            {{ money(workspaceRate) }}.</span
                        >
                    </p>
                    <p role="status">
                        {{
                            plan.features?.live_inputs
                                ? "Incoming camera inputs are active."
                                : "Incoming camera inputs are off."
                        }}
                    </p>
                    <p>
                        Studio Live adds incoming camera feeds. Removing it
                        keeps your saved cameras.
                    </p>
                    <button
                        type="button"
                        class="billing-pay"
                        :disabled="liveForm.processing"
                        @click="toggleLive"
                    >
                        {{
                            cameraAccess
                                ? "Remove Studio Live"
                                : "Add Studio Live"
                        }}
                    </button>
                    <p
                        v-for="(error, key) in liveForm.errors"
                        :key="key"
                        role="alert"
                    >
                        {{ error }}
                    </p>
                </div>
                <p
                    v-else-if="authenticated && plan.studio_live"
                    class="billing-note"
                >
                    Studio Live:
                    {{
                        plan.features?.live_inputs
                            ? "Active"
                            : plan.studio_live.enabled
                              ? "Camera settings saved"
                              : "Off"
                    }}
                </p>
                <p
                    v-if="authenticated && plan.studio_live?.ends_at"
                    class="billing-note"
                >
                    Studio Live access {{ cameraAccess ? "ends" : "ended" }}
                    {{ date(plan.studio_live.ends_at) }}. Renewal choices apply
                    to the next period.
                </p>
                <p
                    v-if="
                        authenticated &&
                        plan.is_owner &&
                        plan.studio_live &&
                        !plan.studio_live.can_manage
                    "
                    class="billing-note"
                >
                    Studio is required before you can add Studio Live.
                    <a href="#renew-studio">View Studio plans</a>
                </p>
                <p v-if="authenticated && !plan.is_owner">
                    Your workspace owner manages Studio Live.
                </p>
            </section>
            <section v-if="authenticated && plan.is_owner && autoRenewal" class="billing-card account-section">
                <h2>Automatic renewal</h2>
                <p role="status">{{ renewalStatus }}</p>
                <p v-if="hasRenewal">
                    {{ money(autoRenewal.amount) }} per {{ autoRenewal.interval === "annual" ? "year" : "month" }}.
                    <template v-if="autoRenewal.status === 'active' && autoRenewal.next_charge_at">
                        Next charge on <time :datetime="autoRenewal.next_charge_at">{{ date(autoRenewal.next_charge_at) }}</time>.
                    </template>
                </p>
                <template v-if="hasRenewal">
                    <button v-if="!confirmCancellation" type="button" class="billing-pay" @click="confirmCancellation = true">{{ autoRenewal.status === "cancellation_pending" ? "Retry cancellation" : "Cancel automatic renewal" }}</button>
                    <div v-else @keydown.esc="confirmCancellation = false">
                        <p v-if="autoRenewal.status === 'cancellation_pending'">Retry removing the saved payment authorization with Squad?</p>
                        <p v-else>Stop future automatic renewals? Your current paid access continues through its expiry date.</p>
                        <button type="button" class="billing-pay" :disabled="cancelRenewalForm.processing" @click="cancelAutoRenewal">Confirm cancellation</button>
                        <button type="button" class="billing-pay" :disabled="cancelRenewalForm.processing" @click="confirmCancellation = false">{{ autoRenewal.status === "cancellation_pending" ? "Go back" : "Keep automatic renewal" }}</button>
                    </div>
                </template>
                <p v-for="(error, key) in cancelRenewalForm.errors" :key="key" role="alert" class="billing-error">{{ error }}</p>
            </section>
            <div
                v-if="!plan.complimentary_active"
                class="billing-grid"
                :class="{ 'signed-billing': authenticated }"
            >
                <article v-if="!authenticated" class="billing-card">
                    <h2>CuePath Studio Bible</h2>
                    <p class="billing-price">Free</p>
                    <p>
                        Show a passage in two languages side by side. Present
                        Scripture on a projector, or add CuePath’s live output
                        link as a source in OBS.
                    </p>
                    <ul>
                        <li>
                            <Check :size="17" />Search for passages in your
                            chosen Bible translation
                        </li>
                        <li>
                            <Check :size="17" />Bookmark passages and preview
                            the next verse
                        </li>
                        <li>
                            <Check :size="17" />Present verses full screen, on
                            either side or in the lower quarter
                        </li>
                    </ul>
                    <p class="billing-note">
                        Other production sections appear as static previews on
                        the Free plan.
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
                        >Open Bible Studio</a
                    >
                </article>
                <article
                    v-if="!authenticated || plan.is_owner"
                    class="billing-card billing-paid"
                    :id="authenticated ? undefined : 'studio-live'"
                >
                    <h2 v-if="authenticated" id="renew-studio">
                        Choose or renew Studio
                    </h2>
                    <div class="billing-card-heading">
                        <component :is="authenticated ? 'h3' : 'h2'">{{
                            selectedPlan?.name || "CuePath Studio"
                        }}</component>
                        <span
                            v-if="
                                authenticated &&
                                Date.parse(plan.payment_paid_until) >
                                    Date.now() &&
                                selectedPlan?.slug === paymentSlug
                            "
                            class="billing-current"
                            >Current paid plan</span
                        >
                        <span v-else-if="changingPlan" class="billing-current"
                            >Change of plan</span
                        >
                    </div>
                    <p v-if="!authenticated && studioTrialOffer">
                        New workspaces can start a two-month Studio trial
                        without a card. Studio Live is optional.
                    </p>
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
                                    name="billing-interval"
                                    type="radio"
                                    value="monthly"
                                />Monthly</label
                            ><label
                                ><input
                                    v-model="form.interval"
                                    name="billing-interval"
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
                        <p v-if="selectedPlan?.slug === 'paid'">
                            Run your event from one workspace. Cue lyrics,
                            graphics, slides and media, edit live captions, and
                            bring your entire live output into OBS through a
                            single URL.
                        </p>
                        <details v-if="authenticated">
                            <summary>View plan details</summary>
                            <StudioPlanBenefits :plan="selectedPlan" />
                        </details>
                        <StudioPlanBenefits v-else :plan="selectedPlan" />
                        <section v-if="catalogLive" class="live-details">
                            <h3>Studio Live</h3>
                            <p>
                                Optional add-on · {{ money(liveAmount) }} /
                                {{
                                    form.interval === "annual"
                                        ? "year"
                                        : "month"
                                }}
                                <span v-if="catalogLive.beta"
                                    >· Beta Features</span
                                >
                            </p>
                            <p>
                                Requires Studio. Preview the picture and sound
                                before you take the shot live with graphics and
                                captions.
                            </p>
                            <ul>
                                <li>
                                    Professional camera inputs — Connect a stage
                                    or panel camera through a capture card.
                                </li>
                                <li>
                                    Remote camera feeds — Share an invite link
                                    or QR code so a contributor can send a
                                    camera feed from their phone.
                                </li>
                                <li>
                                    Live camera switching — Prepare the next
                                    camera in Preview and choose when it goes on
                                    air.
                                </li>
                                <li>
                                    Local programme recording —
                                    Where enabled, save the finished picture and sound to your
                                    device.
                                </li>
                                <li>
                                    Direct livestreaming — Where enabled, stream
                                    your programme to YouTube (beta). Facebook streaming is coming soon.
                                </li>
                            </ul>
                            <a
                                v-if="!authenticated"
                                :href="appUrl + '/billing#studio-live'"
                                class="billing-pay"
                                >Add Studio Live</a
                            >
                            <h4 v-if="authenticated">
                                {{ changingPlan ? "Your plan change" : plan.payment_paid_until ? "Your renewal" : "Your purchase" }}
                            </h4>
                            <p
                                v-if="
                                    catalogLive.effective_at &&
                                    catalogLive['future_' + periodKey] != null
                                "
                            >
                                From {{ date(catalogLive.effective_at) }},
                                Studio Live costs
                                {{ money(catalogLive["future_" + periodKey]) }}
                                per
                                {{
                                    form.interval === "annual"
                                        ? "year"
                                        : "month"
                                }}. With Studio, the total is
                                {{
                                    money(
                                        selectedPrice +
                                            catalogLive["future_" + periodKey],
                                    )
                                }}. Choose whether to include Live at manual
                                renewal.
                            </p>
                            <fieldset
                                class="renewal-choices"
                                v-if="
                                    authenticated &&
                                    plan.is_owner &&
                                    liveAmount > 0
                                "
                            >
                                <legend>
                                    Include Studio Live in your {{ form.interval }} plan?
                                </legend>
                                <label
                                    ><input
                                        required
                                        type="radio"
                                        name="live-renewal"
                                        v-model="includeLive"
                                        :value="false"
                                    />
                                    Continue with {{ selectedPlan.name }} ·
                                    {{ money(selectedPrice) }} /
                                    {{
                                        form.interval === "annual"
                                            ? "year"
                                            : "month"
                                    }}</label
                                ><label
                                    ><input
                                        required
                                        type="radio"
                                        name="live-renewal"
                                        v-model="includeLive"
                                        :value="true"
                                    />
                                    {{
                                        cameraAccess
                                            ? "Keep Studio Live"
                                            : "Add Studio Live"
                                    }}
                                    ·
                                    {{ money(selectedPrice + liveAmount) }} /
                                    {{
                                        form.interval === "annual"
                                            ? "year"
                                            : "month"
                                    }}</label
                                >
                            </fieldset>
                            <div aria-live="polite" aria-atomic="true">
                                <p
                                    v-if="
                                        liveAmount > 0 && includeLive === null
                                    "
                                >
                                    Studio {{ money(selectedPrice) }} · Optional
                                    Studio Live {{ money(liveAmount) }} per
                                    {{
                                        form.interval === "annual"
                                            ? "year"
                                            : "month"
                                    }}.
                                </p>
                                <p v-else>
                                    Studio {{ money(selectedPrice) }} · Studio
                                    Live
                                    {{
                                        (liveAmount > 0 && !includeLive) || (authenticated && liveAmount === 0 && !cameraAccess)
                                            ? "Not included"
                                            : money(liveAmount)
                                    }}
                                    ·
                                    {{
                                        form.interval === "annual"
                                            ? "Annual total"
                                            : "Monthly total"
                                    }}
                                    {{
                                        money(
                                            selectedPrice +
                                                (includeLive ? liveAmount : 0),
                                        )
                                    }}
                                </p>
                            </div>
                        </section>
                        <p class="billing-note">
                            This payment buys one {{ form.interval === "annual" ? "year" : "month" }} of access.
                            Renewing early adds time to your current access.
                        </p>
                        <label v-if="canEnroll" class="automatic-renewal-choice">
                            <input type="checkbox" v-model="autoRenew" :disabled="form.processing" />
                            <span>Automatically renew {{ selectedPlan.name }} at {{ money(recurringTotal) }}
                            every {{ form.interval === "annual" ? "year" : "month" }} using my card through Squad.
                            I can cancel future renewals in Billing.</span>
                        </label>
                        <div
                            v-if="form.errors.stale_quote"
                            ref="quoteNotice"
                            tabindex="-1"
                            role="alert"
                            class="billing-error"
                        >
                            <strong>Review your updated price</strong>
                            <p>{{ form.errors.stale_quote }}</p>
                            <p>
                                Review the refreshed amounts and choose again
                                before checkout.
                            </p>
                        </div>
                        <p
                            v-for="(error, key) in otherCheckoutErrors"
                            :key="key"
                            class="billing-error"
                            role="alert"
                        >
                            {{ error }}
                        </p>
                        <a
                            v-if="!authenticated"
                            :href="studioTrialOffer ? '/start/register' : '/start/billing'"
                            class="billing-pay"
                            >{{ studioTrialOffer?.label ?? "Choose Studio" }}</a
                        >
                        <small v-if="!authenticated && studioTrialOffer" class="billing-note">
                            {{ studioTrialOffer.note }}
                        </small>
                        <p
                            v-if="switchBlocked && plan.is_owner"
                            class="billing-note"
                        >
                            You can change plans after your paid period ends on
                            <time :datetime="plan.payment_paid_until">{{
                                new Date(
                                    plan.payment_paid_until,
                                ).toLocaleString(undefined, {
                                    dateStyle: "long",
                                    timeStyle: "long",
                                })
                            }}</time>.
                        </p>
                        <p
                            v-else-if="changingPlan && plan.is_owner"
                            class="billing-note"
                        >
                            Completing this payment will change your paid plan
                            to {{ selectedPlan.name }}.
                        </p>
                        <button
                            v-if="authenticated && plan.is_owner"
                            class="billing-pay"
                            :disabled="
                                !checkoutReady ||
                                form.processing ||
                                switchBlocked ||
                                !selectedPlan ||
                                (liveAmount > 0 && includeLive === null)
                            "
                        >
                            <CreditCard :size="18" />{{
                                form.processing
                                    ? "Opening checkout…"
                                    : changingPlan
                                      ? "Change plan with Squad"
                                      : plan.trial?.active &&
                                          !plan.payment_paid_until
                                        ? "Choose Studio with Squad"
                                        : plan.payment_paid_until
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
            <section v-if="!authenticated" class="billing-output">
                <h2>Projector and live output</h2>
                <p>
                    Both plans include a silent projector view and a private
                    live output URL. Add the URL as a browser source in OBS or
                    another compatible production tool. Select Send Live to
                    change what your audience sees.
                </p>
            </section>
            <section
                v-if="authenticated && plan.is_owner && !plan.complimentary_active && testCheckout"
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
                                : `Open ${money(testCheckout.amount)} test checkout`
                        }}
                    </button>
                </form>
            </section>
            <section
                v-if="plan.plan === 'paid'"
                class="billing-usage"
                aria-label="Workspace usage"
            >
                <h2>Usage and receipts</h2>
                <p>Workspace storage</p>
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
                v-if="authenticated && plan.is_owner"
                class="billing-history"
                aria-labelledby="history-title"
            >
                <h2 id="history-title">Payment receipts</h2>
                <p v-if="!payments?.length">No payments recorded.</p>
                <div v-else class="billing-table">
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
        <footer v-if="!authenticated"><a href="/privacy-policy">Privacy policy</a> <a href="/terms-of-service">Terms of service</a></footer>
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
    font-family: var(--cuepath-font-display);
    font-weight: var(--cuepath-weight-secondary);
    letter-spacing: normal;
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
.billing-grid.signed-billing {
    grid-template-columns: minmax(0, 1fr);
}
.account-section {
    margin-block: 1rem;
}
.billing-page :is(a, button, input, select, summary):focus-visible {
    outline: 3px solid var(--ink);
    box-shadow: 0 0 0 3px var(--surface);
    outline-offset: 3px;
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
.automatic-renewal-choice { display: flex; align-items: baseline; gap: .6rem; padding-block: .75rem; }
.automatic-renewal-choice input { flex: none; }
.billing-note {
    font-size: 12px;
    line-height: 1.7;
    color: var(--muted);
}
.live-management {
    margin-block: 1.5rem;
    padding: 1rem;
    border: 1px solid currentColor;
    border-radius: 5px;
    display: grid;
    gap: 0.75rem;
}
.live-management p > span {
    display: block;
}
.live-management > :is(h3, p, button) {
    margin: 0;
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
.renewal-choices {
    display: grid;
    gap: 0.5rem;
    min-inline-size: 0;
    margin-block: 1rem;
    border: 1px solid var(--border);
    padding: 1rem;
}
.renewal-choices label {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    min-height: 44px;
    line-height: 1.5;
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
@media (max-width: 850px) {
    footer a {
        display: inline-flex;
        align-items: center;
        min-height: 44px;
    }
}
</style>
