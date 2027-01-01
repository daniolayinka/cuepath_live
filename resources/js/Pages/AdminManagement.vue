<script setup>
import { api } from "../lib/api";
import { computed, ref, watch } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import AdminShell from "../Components/AdminShell.vue";
import CuePathGlyph from "../Components/CuePathGlyph.vue";
import CustomerFunnel from "../Components/CustomerFunnel.vue";
const props = defineProps({
    navigation: Array,
    staffRole: String,
    urls: Object,
    section: String,
    emailReadiness: Object,
    funnel: Object,
    automationsUrl: String,
    status: String,
    plans: Array,
    featureOptions: Array,
    selectedPlan: Object,
    storePlanUrl: String,
    hardStorageLimit: Number,
    target: Object,
    access: Object,
    canManageAccounts: Boolean,
    canGrant: Boolean,
    canSend: Boolean,
    protectedTarget: Boolean,
    roleOptions: Array,
    members: Array,
    actionUrl: String,
    recoveryUrl: String,
    revealUrl: String,
    customers: Object,
    stageCounts: Object,
    events: Array,
    filters: Object,
    messages: Object,
    trackingSince: String,
    draftFollowupUrl: String,
    failedJobs: Object,
    failedMedia: Object,
    queueDriver: String,
    mailDriver: String,
    followupCounts: Array,
    appUrl: String,
});
const caseReference = ref("");
const revealedEmail = ref("");
const revealError = ref("");
watch(
    () => props.target?.id,
    () => {
        caseReference.value = revealedEmail.value = revealError.value = "";
    },
);
async function revealEmail() {
    const url = props.revealUrl;
    try {
        const result = await api(url, "POST", {
            case_reference: caseReference.value,
        });
        if (props.revealUrl === url) revealedEmail.value = result.email;
    } catch (error) {
        if (props.revealUrl === url) revealError.value = error.message;
    }
}
const titles = {
    plans: "Plans",
    account: "Account management",
    marketing: "Customer journey",
    operations: "Operations",
};
const title = computed(() => titles[props.section]);
const studioFeatureGlyphs = new Set([
    "lower_third",
    "excerpt",
    "song",
    "transcribe",
    "ticker",
    "video",
    "file",
]);
const planFields = () => ({
    slug: props.selectedPlan?.slug || "",
    name: props.selectedPlan?.name || "",
    monthly_naira: (props.selectedPlan?.monthly_amount || 0) / 100,
    annual_naira: (props.selectedPlan?.annual_amount || 0) / 100,
    live_monthly_naira:
        (props.selectedPlan?.studio_live?.future_monthly_amount || 0) / 100,
    live_annual_naira:
        (props.selectedPlan?.studio_live?.future_annual_amount || 0) / 100,
    live_effective_at:
        props.selectedPlan?.studio_live?.effective_at?.slice(0, 16) || "",
    storage_gb: (props.selectedPlan?.storage_bytes || 2e9) / 1e9,
    additional_members: props.selectedPlan?.additional_members ?? 2,
    features: props.selectedPlan?.features || ["song"],
    active: props.selectedPlan?.active ?? true,
    public: props.selectedPlan?.public ?? true,
    version: props.selectedPlan?.version || 0,
    reason: "",
});
const planForm = useForm(planFields());
const accountForm = useForm({
    version: props.target?.management_version || 0,
    action: "revoke_sessions",
    role: props.target?.staff_role || "customer",
    plan_slug: "paid",
    expires_at: "",
    reason: "",
    tags_csv: (props.target?.customer_tags || []).join(", "),
    tags: [],
});
const recovery = useForm({ reason: "" });
const filterForm = useForm({
    stage: props.filters?.stage || "",
    days: props.filters?.days || 30,
    search: props.filters?.search || "",
});
const draft = useForm({ user_id: "", subject: "", body: "", reason: "" });
const messageAction = useForm({ action: "queue" });
const money = (amount) =>
    new Intl.NumberFormat("en-NG", {
        style: "currency",
        currency: "NGN",
        maximumFractionDigits: 2,
    }).format(amount / 100);
const date = (value) =>
    value
        ? new Date(
              value.includes("T") ? value : value.replace(" ", "T") + "Z",
          ).toLocaleString("en-NG", {
              dateStyle: "medium",
              timeStyle: "short",
              timeZone: "Africa/Lagos",
          })
        : "—";
function previewMessage(message) {
    return message.body
        .replaceAll("{{name}}", message.recipient_name)
        .replaceAll("{{subscription_url}}", props.appUrl + "/billing");
}
const label = (value) => value?.replaceAll("_", " ");
watch(
    () => [props.selectedPlan?.slug, props.selectedPlan?.version],
    () => {
        planForm.defaults(planFields());
        planForm.reset();
        planForm.clearErrors();
    },
);
watch(
    () => props.target?.management_version,
    () => {
        accountForm.version = props.target?.management_version;
        accountForm.reason = "";
        accountForm.clearErrors();
    },
);
function savePlan() {
    if (props.selectedPlan)
        planForm.put(props.urls.plans + "/" + props.selectedPlan.slug, {
            preserveScroll: true,
        });
    else planForm.post(props.storePlanUrl, { preserveScroll: true });
}
function act(message, action) {
    messageAction.action = action;
    messageAction.post(props.urls.marketing + "/followups/" + message.id, {
        preserveScroll: true,
    });
}
function prepare(customer) {
    draft.user_id = customer.id;
    document.getElementById("followup-subject")?.focus();
}
const stages = [
    "unverified",
    "onboarding",
    "free_workspace",
    "checkout_pending",
    "checkout_failed",
    "expired",
    "active_access",
];
</script>
<template>
    <AdminShell
        :navigation="navigation"
        :staff-role="staffRole"
        :urls="urls"
        :section="section === 'account' ? 'accounts' : section"
        :title="title"
        :badge="
            section === 'operations'
                ? 'Operational records'
                : 'Management controls'
        "
    >
        <p v-if="status" role="status" class="notice">{{ status }}</p>
        <template v-if="section === 'plans'">
            <p class="intro">
                Create and manage paid plans. New checkout amounts come from
                this catalogue. Existing payment receipts keep their original
                amounts. Limit and feature changes apply to accounts using the
                plan.
            </p>
            <div class="table-wrap" tabindex="0">
                <table>
                    <thead>
                        <tr>
                            <th>Plan</th>
                            <th>Monthly / annual</th>
                            <th>Storage / members</th>
                            <th>Availability</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="plan in plans" :key="plan.slug">
                            <td>
                                <strong>{{ plan.name }}</strong><small>{{
                                    plan.slug
                                }}</small>
                            </td>
                            <td>
                                {{ money(plan.monthly_amount)
                                }}<small
                                    >{{
                                        money(plan.annual_amount)
                                    }}
                                    yearly</small
                                >
                            </td>
                            <td>
                                {{ plan.storage_bytes / 1e9 }} GB<small
                                    >{{ plan.additional_members }} additional
                                    members</small
                                >
                            </td>
                            <td>
                                {{ plan.active ? "Active" : "Retired"
                                }}<small>{{
                                    plan.public
                                        ? "Public checkout"
                                        : "Not listed"
                                }}</small>
                            </td>
                            <td>
                                <Link :href="urls.plans + '?plan=' + plan.slug"
                                    >Edit plan →</Link
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <section class="management-panel">
                <div class="panel-heading">
                    <h2>
                        {{
                            selectedPlan
                                ? "Edit " + selectedPlan.name
                                : "Create a plan"
                        }}
                    </h2>
                    <Link v-if="selectedPlan" :href="urls.plans"
                        >Create another plan</Link
                    >
                </div>
                <form @submit.prevent="savePlan">
                    <div class="form-grid">
                        <label
                            >Plan identifier<input
                                v-model="planForm.slug"
                                :readonly="Boolean(selectedPlan)"
                                pattern="[a-z0-9]+(-[a-z0-9]+)*"
                                maxlength="40"
                                required
                                placeholder="e.g. event-team" /></label
                        ><label
                            >Plan name<input
                                v-model="planForm.name"
                                maxlength="80"
                                required /></label
                        ><label
                            >Monthly price (₦)<input
                                v-model="planForm.monthly_naira"
                                type="number"
                                min="1"
                                step="0.01"
                                required /></label
                        ><label
                            >Annual price (₦)<input
                                v-model="planForm.annual_naira"
                                type="number"
                                min="1"
                                step="0.01"
                                required /></label
                        ><label
                            >Studio Live monthly (₦)<input
                                v-model="planForm.live_monthly_naira"
                                type="number"
                                min="0"
                                step="0.01"
                                required /></label
                        ><label
                            >Studio Live annual (₦)<input
                                v-model="planForm.live_annual_naira"
                                type="number"
                                min="0"
                                step="0.01"
                                required /></label
                        ><label
                            >Live price effective from (UTC)<input
                                v-model="planForm.live_effective_at"
                                type="datetime-local" /></label
                        ><label
                            >Storage (GB)<input
                                v-model="planForm.storage_gb"
                                type="number"
                                min="0.001"
                                :max="hardStorageLimit / 1e9"
                                step="0.001"
                                required /></label
                        ><label
                            >Additional team members<input
                                v-model="planForm.additional_members"
                                type="number"
                                min="0"
                                max="100"
                                required
                        /></label>
                    </div>
                    <p class="help">
                        Studio Live is optional. A positive price requires the
                        owner's choice at manual renewal.
                        <span v-if="selectedPlan?.studio_live?.beta"
                            >Current offer: ₦0 · Beta Features.</span
                        >
                    </p>
                    <fieldset>
                        <legend>Included features</legend>
                        <div class="feature-grid">
                            <label
                                v-for="feature in featureOptions"
                                :key="feature"
                                class="check"
                                ><input
                                    v-model="planForm.features"
                                    type="checkbox"
                                    :value="feature"
                                    :disabled="feature === 'song'"
                                /><CuePathGlyph
                                    v-if="studioFeatureGlyphs.has(feature)"
                                    :name="feature"
                                    :variant="
                                        planForm.features.includes(feature)
                                            ? 'solid'
                                            : 'outline'
                                    "
                                    :size="16"
                                />{{ label(feature) }}</label
                            >
                        </div>
                    </fieldset>
                    <label class="check"
                        ><input
                            v-model="planForm.active"
                            type="checkbox"
                        />Allow new purchases and grants</label
                    ><label class="check"
                        ><input v-model="planForm.public" type="checkbox" />List
                        in public checkout</label
                    ><label
                        >Reason for this plan change<textarea
                            v-model="planForm.reason"
                            minlength="5"
                            maxlength="500"
                            rows="2"
                            required
                        ></textarea>
                    </label>
                    <p class="help">
                        Bible presentation is free for every workspace. Retiring
                        a plan stops new purchases; existing access is
                        preserved. Server storage cap:
                        {{ hardStorageLimit / 1e9 }} GB.
                    </p>
                    <p
                        v-for="(error, key) in planForm.errors"
                        :key="key"
                        role="alert"
                        class="error"
                    >
                        {{ error }}
                    </p>
                    <button :disabled="planForm.processing">
                        {{ selectedPlan ? "Save plan" : "Create plan" }}
                    </button>
                </form>
            </section>
        </template>
        <template v-else-if="section === 'account'">
            <Link :href="urls.accounts" class="back">← All accounts</Link>
            <section class="management-panel">
                <h2>{{ target.name }}</h2>
                <p>{{ target.email }} · #{{ target.id }}</p>
                <div class="facts">
                    <div>
                        <small>Account status</small
                        ><strong>{{
                            target.is_active ? "Active" : "Suspended"
                        }}</strong>
                    </div>
                    <div>
                        <small>Platform role</small
                        ><strong>{{ target.display_role }}</strong>
                    </div>
                    <div>
                        <small>Email</small
                        ><strong>{{
                            target.email_verified_at ? "Verified" : "Unverified"
                        }}</strong>
                    </div>
                    <div>
                        <small>Workspace</small
                        ><strong>{{
                            target.account_owner_id
                                ? "Member of #" + target.account_owner_id
                                : "Owner"
                        }}</strong>
                    </div>
                    <div>
                        <small>Effective access</small
                        ><strong
                            >{{ access.plan_name }} · {{ access.plan }}</strong
                        >
                    </div>
                    <div>
                        <small>Paid receipt access through</small
                        ><strong>{{ date(target.paid_until) }}</strong>
                    </div>
                    <div>
                        <small>Complimentary access through</small
                        ><strong>{{ date(target.complimentary_until) }}</strong>
                    </div>
                    <div>
                        <small>Recorded storage / seats</small
                        ><strong
                            >{{ (access.storage_used_bytes / 1e9).toFixed(2) }}
                            GB ·
                            {{
                                members.filter((member) => member.is_active)
                                    .length
                            }}
                            members</strong
                        >
                    </div>
                </div>
            </section>
            <form
                v-if="revealUrl"
                class="management-panel"
                @submit.prevent="revealEmail"
            >
                <label
                    >Support case reference<input
                        v-model="caseReference"
                        required
                        pattern="[A-Za-z0-9][A-Za-z0-9_\-]{2,63}"
                        maxlength="64"
                /></label>
                <button type="submit">Reveal account email</button>
                <output>{{ revealedEmail }}</output>
                <p v-if="revealError" role="alert">{{ revealError }}</p>
            </form>
            <div class="management-grid">
                <section v-if="!protectedTarget" class="management-panel">
                    <h2>Account actions</h2>
                    <form
                        @submit.prevent="
                            accountForm
                                .transform((data) => ({
                                    ...data,
                                    tags: (data.tags_csv || '')
                                        .split(',')
                                        .map((tag) => tag.trim().toLowerCase())
                                        .filter(Boolean),
                                }))
                                .post(actionUrl, { preserveScroll: true })
                        "
                    >
                        <label
                            >Action<select v-model="accountForm.action">
                                <option value="revoke_sessions">
                                    Revoke sessions and pairings
                                </option>
                                <template v-if="canManageAccounts"
                                    ><option
                                        :value="
                                            target.is_active
                                                ? 'suspend'
                                                : 'reactivate'
                                        "
                                    >
                                        {{
                                            target.is_active
                                                ? "Suspend account / workspace"
                                                : "Reactivate account"
                                        }}
                                    </option>
                                    <option value="tags">
                                        Set customer tags
                                    </option>
                                    <option value="role">
                                        Change platform role
                                    </option>
                                    <option
                                        v-if="
                                            canGrant && !target.account_owner_id
                                        "
                                        value="grant_access"
                                    >
                                        Grant / extend complimentary access
                                    </option>
                                    <option
                                        v-if="
                                            canGrant && !target.account_owner_id
                                        "
                                        value="revoke_access"
                                    >
                                        Revoke complimentary access
                                    </option></template
                                >
                            </select></label
                        ><label v-if="accountForm.action === 'tags'"
                            >Customer tags<input
                                v-model="accountForm.tags_csv"
                                placeholder="church, education, events"
                            /><small
                                >Comma-separated lowercase tags; use hyphens
                                between words.</small
                            ></label
                        ><label v-if="accountForm.action === 'role'"
                            >Platform role<select v-model="accountForm.role">
                                <option
                                    v-for="role in roleOptions"
                                    :key="role"
                                    :value="role"
                                >
                                    {{ role }}
                                </option>
                            </select></label
                        ><template v-if="accountForm.action === 'grant_access'"
                            ><label
                                >Complimentary plan<select
                                    v-model="accountForm.plan_slug"
                                >
                                    <option
                                        v-for="plan in plans.filter(
                                            (plan) => plan.active,
                                        )"
                                        :key="plan.slug"
                                        :value="plan.slug"
                                    >
                                        {{ plan.name }}
                                    </option>
                                </select></label
                            ><label
                                >Access expiry · Africa/Lagos<input
                                    v-model="accountForm.expires_at"
                                    type="datetime-local"
                                    required /></label></template
                        ><label
                            >Reason<textarea
                                v-model="accountForm.reason"
                                minlength="5"
                                maxlength="500"
                                rows="3"
                                required
                            ></textarea>
                        </label>
                        <p class="help">
                            Suspending an owner blocks the workspace and revokes
                            team sessions and pairings. Complimentary grants do
                            not create payment receipts; revoking them preserves
                            any paid access. Your own access and the last active
                            administrator are protected.
                        </p>
                        <p
                            v-for="(error, key) in accountForm.errors"
                            :key="key"
                            class="error"
                            role="alert"
                        >
                            {{ error }}
                        </p>
                        <button :disabled="accountForm.processing">
                            Apply account action
                        </button>
                    </form>
                </section>
                <section v-if="!protectedTarget" class="management-panel">
                    <h2>Password recovery</h2>
                    <p class="help">
                        Send the normal password reset email to the account
                        owner. No password or reset token is displayed here.
                    </p>
                    <form
                        @submit.prevent="
                            recovery.post(recoveryUrl, { preserveScroll: true })
                        "
                    >
                        <label
                            >Recovery reason<textarea
                                v-model="recovery.reason"
                                minlength="5"
                                maxlength="500"
                                required
                                rows="3"
                            ></textarea>
                        </label>
                        <p
                            v-for="(error, key) in recovery.errors"
                            :key="key"
                            role="alert"
                            class="error"
                        >
                            {{ error }}
                        </p>
                        <button :disabled="recovery.processing">
                            Send recovery email
                        </button>
                    </form>
                    <h2 class="subheading">Workspace members</h2>
                    <p
                        v-for="member in members"
                        :key="member.id"
                        class="member"
                    >
                        <Link :href="urls.accounts + '/' + member.id"
                            >{{ member.name }} · #{{ member.id }}</Link
                        ><small>{{
                            member.is_active ? "Active" : "Inactive"
                        }}</small>
                    </p>
                    <p v-if="!members.length" class="help">No team members.</p>
                </section>
            </div>
        </template>
        <template v-else-if="section === 'marketing'">
            <div class="button-row">
                <Link :href="automationsUrl">Manage automated reminders →</Link
                ><Link :href="urls.operations">Check email readiness →</Link>
            </div>
            <p class="intro">
                Current customer lifecycle states, based on owner accounts and
                live payment records. Journey events are recorded from new
                activity; historical events are not reconstructed. Signed signup
                links connect tracked public visits to the app. Browser
                identifiers are not counts of unique people.
            </p>
            <div class="stage-grid">
                <Link
                    v-for="stage in stages"
                    :key="stage"
                    :href="urls.marketing + '?stage=' + stage"
                    ><small>{{ label(stage) }}</small
                    ><strong>{{ stageCounts[stage] || 0 }}</strong></Link
                >
            </div>
            <section class="management-panel">
                <h2>Recorded events · last 30 days</h2>
                <p class="help">
                    First recorded activity: {{ date(trackingSince) }}. These
                    event counts are not a conversion rate.
                </p>
                <div class="event-counts">
                    <span v-for="event in events" :key="event.event"
                        >{{ label(event.event) }}
                        <strong>{{ event.total }}</strong></span
                    >
                    <p v-if="!events.length" class="help">
                        New activity will appear here.
                    </p>
                </div>
            </section>
            <CustomerFunnel v-if="funnel" :report="funnel" />
            <form
                class="filters"
                @submit.prevent="filterForm.get(urls.marketing)"
            >
                <label
                    >Funnel reporting period<select v-model="filterForm.days">
                        <option :value="7">Last 7 days</option>
                        <option :value="30">Last 30 days</option>
                        <option :value="90">Last 90 days</option>
                    </select></label
                ><label
                    >Lifecycle stage<select v-model="filterForm.stage">
                        <option value="">All stages</option>
                        <option
                            v-for="stage in stages"
                            :key="stage"
                            :value="stage"
                        >
                            {{ label(stage) }}
                        </option>
                    </select></label
                ><label
                    >Search customers<input
                        v-model="filterForm.search"
                        maxlength="100"
                        placeholder="Name" /></label
                ><button :disabled="filterForm.processing">
                    Filter customers
                </button>
            </form>
            <div class="table-wrap" tabindex="0">
                <table>
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th>Stage</th>
                            <th>Email preference</th>
                            <th>Follow-up</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="customer in customers.data"
                            :key="customer.id"
                        >
                            <td>
                                <Link
                                    v-if="customer.account_url"
                                    :href="customer.account_url"
                                    ><strong>{{ customer.name }}</strong></Link
                                ><strong v-else>{{ customer.name }}</strong
                                ><small>{{ customer.email }}</small
                                ><small
                                    >Joined
                                    {{ date(customer.created_at) }}</small
                                >
                            </td>
                            <td>{{ label(customer.stage) }}</td>
                            <td>
                                {{
                                    customer.marketing_opt_in
                                        ? "Opted in"
                                        : "Not opted in"
                                }}
                            </td>
                            <td>
                                <button
                                    type="button"
                                    class="secondary"
                                    @click="prepare(customer)"
                                >
                                    Prepare draft</button
                                ><small>{{
                                    customer.eligible
                                        ? "Eligible for a follow-up"
                                        : "Not currently eligible to send"
                                }}</small>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="!customers.data.length" class="empty">
                    No matching customers.
                </p>
            </div>
            <nav class="pagination" aria-label="Customer pagination">
                <span>{{ customers.total }} customers</span>
                <div>
                    <Link
                        v-if="customers.prev_page_url"
                        :href="customers.prev_page_url"
                        >Previous</Link
                    ><Link
                        v-if="customers.next_page_url"
                        :href="customers.next_page_url"
                        >Next</Link
                    >
                </div>
            </nav>
            <section class="management-panel">
                <h2>Prepare a subscription follow-up</h2>
                <p class="help">
                    Create a draft first, then review and queue it separately.
                    Sending requires opt-in, an active, email-verified owner
                    account at least 24 hours old, no active paid/complimentary
                    access, and no accepted follow-up in the previous 72 hours.
                    Eligibility is checked again by the worker.
                </p>
                <form
                    @submit.prevent="
                        draft.post(draftFollowupUrl, {
                            preserveScroll: true,
                            onSuccess: () =>
                                draft.reset('subject', 'body', 'reason'),
                        })
                    "
                >
                    <div class="form-grid">
                        <label
                            >Customer account ID<input
                                v-model="draft.user_id"
                                type="number"
                                min="1"
                                required /></label
                        ><label for="followup-subject"
                            >Email subject<input
                                id="followup-subject"
                                v-model="draft.subject"
                                maxlength="150"
                                required
                        /></label>
                    </div>
                    <label
                        >Email body<textarea
                            v-model="draft.body"
                            minlength="10"
                            maxlength="5000"
                            rows="6"
                            required
                        ></textarea>
                    </label>
                    <p class="help">
                        Optional placeholders: <code v-pre>{{ name }}</code> and
                        <code v-pre>{{ subscription_url }}</code>. A
                        sign-in/billing action and email-preferences link are
                        appended automatically.
                    </p>
                    <label
                        >Reason for follow-up<textarea
                            v-model="draft.reason"
                            minlength="5"
                            maxlength="500"
                            rows="2"
                            required
                        ></textarea>
                    </label>
                    <p
                        v-for="(error, key) in draft.errors"
                        :key="key"
                        class="error"
                        role="alert"
                    >
                        {{ error }}
                    </p>
                    <button :disabled="draft.processing">
                        Create follow-up draft
                    </button>
                </form>
            </section>
            <section class="management-panel">
                <h2>Review and send follow-ups</h2>
                <p class="help">
                    “Accepted” means the mail transport accepted the message,
                    not confirmed delivery. Failed or interrupted sends require
                    review and are not automatically retried.
                </p>
                <p
                    v-for="(error, key) in messageAction.errors"
                    :key="key"
                    class="error"
                    role="alert"
                >
                    {{ error }}
                </p>
                <article
                    v-for="message in messages.data"
                    :key="message.id"
                    class="message"
                >
                    <div class="panel-heading">
                        <h3>{{ message.subject }}</h3>
                        <span class="management-status">{{
                            message.status
                        }}</span>
                    </div>
                    <p class="help">
                        To {{ message.email }} · {{ label(message.stage) }} ·
                        #{{ message.id }}
                    </p>
                    <p class="email-body">
                        {{ previewMessage(message) }}
                    </p>
                    <p class="help">Reason: {{ message.reason }}</p>
                    <div class="button-row">
                        <button
                            v-if="canSend && message.status === 'draft'"
                            :disabled="messageAction.processing"
                            @click="act(message, 'queue')"
                        >
                            Queue reviewed email</button
                        ><button
                            v-if="
                                canSend &&
                                ['draft', 'queued'].includes(message.status)
                            "
                            class="secondary"
                            :disabled="messageAction.processing"
                            @click="act(message, 'cancel')"
                        >
                            Cancel
                        </button>
                    </div>
                    <small v-if="message.accepted_at"
                        >Transport accepted
                        {{ date(message.accepted_at) }}</small
                    >
                </article>
                <p v-if="!messages.data.length" class="help">
                    No follow-up drafts yet.
                </p>
                <nav class="pagination" aria-label="Follow-up pagination">
                    <Link
                        v-if="messages.prev_page_url"
                        :href="messages.prev_page_url"
                        >Newer</Link
                    ><Link
                        v-if="messages.next_page_url"
                        :href="messages.next_page_url"
                        >Older</Link
                    >
                </nav>
            </section>
        </template>
        <template v-else>
            <section v-if="emailReadiness" class="management-panel">
                <h2>Email and scheduling readiness</h2>
                <p class="help">
                    Checks show this environment's configuration and recent
                    worker/scheduler observations. They do not confirm inbox
                    delivery. Heartbeats use the
                    {{ emailReadiness.cache_store }} cache store.
                </p>
                <p class="help">
                    Elastic Email signed POST/JSON endpoint:
                    <code>{{ emailReadiness.elastic_webhook_url }}</code>.
                    Enable custom postback headers in the sending account to
                    match events to campaign recipients. Cloudways may require
                    support to expose these account-level settings.
                </p>
                <div class="stage-cards readiness-cards">
                    <article
                        v-for="check in emailReadiness.checks"
                        :key="check.key"
                    >
                        <small>{{ check.label }}</small><strong>{{
                            check.state
                        }}</strong>
                        <p class="help">{{ check.detail }}</p>
                    </article>
                </div>
                <p class="help">
                    Campaign mailer: {{ emailReadiness.mailer }}.
                    {{ emailReadiness.queued }} campaign recipients queued ·
                    {{ emailReadiness.uncertain }} uncertain send outcomes.
                    Oldest queued: {{ date(emailReadiness.oldest_queued_at) }}.
                    Last provider event:
                    {{ date(emailReadiness.last_provider_event_at) }}.
                </p>
                <p class="help">
                    Run a supervised worker for
                    <code
                        >{{ emailReadiness.connection }} /
                        {{ emailReadiness.queue }}</code
                    >
                    and Laravel's scheduler. Only enable reminders after
                    reviewing their content and delivery settings.
                </p>
            </section>
            <p class="intro">
                Queue, failed-media and follow-up status records. Private
                customer files, queue payloads, credentials and raw exception
                logs are not displayed.
            </p>
            <section class="management-panel">
                <h2>Default app services</h2>
                <p class="help">
                    Queue: {{ queueDriver }} · Mail: {{ mailDriver }}. Log/array
                    mail is local output, not external delivery. Scheduled
                    publication requires the Laravel scheduler; queued emails
                    require a worker.
                </p>
                <div class="event-counts">
                    <span v-for="item in followupCounts" :key="item.status"
                        >{{ item.status }}
                        <strong>{{ item.total }}</strong></span
                    >
                </div>
            </section>
            <section class="management-panel">
                <h2>Failed queue jobs</h2>
                <div class="table-wrap" tabindex="0">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Queue</th>
                                <th>Connection</th>
                                <th>Failed</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="job in failedJobs.data" :key="job.id">
                                <td>{{ job.uuid }}</td>
                                <td>{{ job.queue }}</td>
                                <td>{{ job.connection }}</td>
                                <td>{{ date(job.failed_at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-if="!failedJobs.data.length" class="empty">
                        No failed queue jobs recorded.
                    </p>
                </div>
                <nav class="pagination" aria-label="Failed job pagination">
                    <Link
                        v-if="failedJobs.prev_page_url"
                        :href="failedJobs.prev_page_url"
                        >Newer</Link
                    ><Link
                        v-if="failedJobs.next_page_url"
                        :href="failedJobs.next_page_url"
                        >Older</Link
                    >
                </nav>
            </section>
            <section class="management-panel">
                <h2>Failed media records</h2>
                <div class="table-wrap" tabindex="0">
                    <table>
                        <thead>
                            <tr>
                                <th>Record</th>
                                <th>Workspace owner</th>
                                <th>Kind</th>
                                <th>Updated</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="media in failedMedia.data"
                                :key="media.id"
                            >
                                <td>{{ media.id }}</td>
                                <td>#{{ media.user_id }}</td>
                                <td>{{ media.kind }}</td>
                                <td>{{ date(media.updated_at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-if="!failedMedia.data.length" class="empty">
                        No failed media records.
                    </p>
                </div>
                <nav class="pagination" aria-label="Failed media pagination">
                    <Link
                        v-if="failedMedia.prev_page_url"
                        :href="failedMedia.prev_page_url"
                        >Newer</Link
                    ><Link
                        v-if="failedMedia.next_page_url"
                        :href="failedMedia.next_page_url"
                        >Older</Link
                    >
                </nav>
                <p class="help">
                    These records do not capture every document conversion
                    error. Retry and deletion remain controlled server-side
                    operations.
                </p>
            </section>
        </template>
    </AdminShell>
</template>
<style scoped>
a {
    color: inherit;
    text-decoration: none;
}
a:hover {
    text-decoration: underline;
}
.intro,
.help,
small {
    color: var(--muted);
    line-height: 1.8;
}
.intro {
    font-size: 14px;
    margin-bottom: 24px;
}
.help,
small {
    font-size: 11px;
}
small {
    display: block;
    margin-top: 5px;
}
.notice {
    padding: 16px 20px;
    background: #8b87ea15;
    border: 1px solid #8b87ea66;
    border-radius: 12px;
    font-size: 13px;
    line-height: 1.8;
    margin-bottom: 24px;
}
.management-panel {
    border: 1px solid var(--line);
    border-radius: 16px;
    padding: 24px;
    margin: 24px 0;
    background: var(--paper);
    min-width: 0;
}
.management-panel h2 {
    font-size: 17px;
    margin: 0 0 18px;
}
.panel-heading {
    display: flex;
    gap: 16px;
    align-items: start;
    justify-content: space-between;
    padding: 0;
}
.panel-heading > a {
    font-size: 12px;
}
.panel-heading h3 {
    font-size: 14px;
}
.form-grid,
.management-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}
.management-grid > .management-panel {
    margin-top: 0;
}
label,
legend {
    display: block;
    font-size: 12px;
    font-weight: 700;
    margin: 16px 0 8px;
}
input:not([type="checkbox"]),
select,
textarea {
    display: block;
    width: 100%;
    min-width: 0;
    border: 1px solid var(--line);
    background: var(--paper);
    color: var(--ink);
    padding: 12px;
    border-radius: 9px;
    font-size: 13px;
    line-height: 1.6;
    margin-top: 8px;
}
textarea {
    resize: vertical;
}
fieldset {
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: 0 16px 16px;
    margin: 18px 0;
}
.check {
    display: flex;
    align-items: center;
    gap: 10px;
    font-weight: 500;
    text-transform: capitalize;
}
.feature-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0 15px;
}
.check input {
    accent-color: #8b87ea;
}
button {
    border: 0;
    border-radius: var(--cuepath-button-radius, 5px);
    background: #d4ef55;
    color: #171d35;
    padding: var(--cuepath-button-padding, 8px 16px);
    font-size: var(--cuepath-button-font-size, 12px);
    font-weight: var(--cuepath-button-font-weight-primary, 700);
    cursor: pointer;
    margin-top: 12px;
    min-height: var(--cuepath-button-height, 36px);
    box-sizing: border-box;
}
button:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.secondary {
    background: transparent;
    border: 1px solid var(--line);
    color: var(--ink);
}
.table-wrap {
    border: 1px solid var(--line);
    border-radius: 12px;
    background: var(--paper);
    overflow-x: auto;
}
table {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    text-align: left;
}
th,
td {
    padding: 16px;
    border-bottom: 1px solid var(--line);
    vertical-align: top;
    line-height: 1.7;
}
th {
    color: var(--muted);
    background: var(--back);
    font-size: 10px;
    text-transform: uppercase;
}
td:first-child {
    min-width: 150px;
}
tbody tr:last-child td {
    border-bottom: 0;
}
.pagination {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 20px;
    margin: 20px 0;
    color: var(--muted);
    font-size: 12px;
}
.pagination > div {
    display: flex;
    gap: 20px;
}
.error {
    color: #cd6565;
    font-size: 12px;
    line-height: 1.8;
}
.facts,
.stage-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 18px;
    margin: 25px 0;
}
.facts strong {
    font-size: 13px;
    overflow-wrap: anywhere;
}
.stage-grid > a {
    border: 1px solid var(--line);
    background: var(--paper);
    border-radius: 13px;
    padding: 20px;
}
.stage-grid strong {
    display: block;
    font-size: 30px;
    margin-top: 10px;
}
.event-counts {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    font-size: 12px;
}
.event-counts > span {
    border: 1px solid var(--line);
    padding: 10px;
    border-radius: 8px;
}
.event-counts strong {
    margin-left: 8px;
}
.filters {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr auto;
    gap: 16px;
    align-items: end;
    margin-bottom: 24px;
}
.filters button {
    margin-bottom: 8px;
}
.message {
    border-top: 1px solid var(--line);
    padding: 22px 0;
}
.email-body {
    white-space: pre-wrap;
    font-size: 13px;
    line-height: 1.8;
    margin: 20px 0;
    overflow-wrap: anywhere;
}
.button-row {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}
.management-status {
    font-size: 10px;
    border: 1px solid var(--line);
    border-radius: 20px;
    padding: 4px 9px;
}
.member {
    border-bottom: 1px solid var(--line);
    padding: 12px 0;
    font-size: 12px;
}
.subheading {
    margin-top: 32px !important;
}
.back {
    display: inline-block;
    margin-bottom: 20px;
    font-size: 12px;
}
.empty {
    padding: 32px 20px;
    font-size: 12px;
    color: var(--muted);
}
a:focus-visible,
button:focus-visible,
input:focus-visible,
select:focus-visible,
textarea:focus-visible,
.table-wrap:focus-visible {
    outline: 3px solid #8b87ea;
    outline-offset: 3px;
}
@media (max-width: 1100px) {
    .management-grid {
        grid-template-columns: 1fr;
    }
    .facts,
    .stage-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 600px) {
    .form-grid,
    .filters {
        grid-template-columns: 1fr;
        gap: 4px;
    }
    .feature-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .management-panel {
        padding: 20px;
    }
    .stage-grid {
        gap: 10px;
    }
    .stage-grid > a {
        padding: 15px;
    }
}
.readiness-cards {
    display: grid;
    gap: 16px;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
}
.readiness-cards article {
    border: 1px solid var(--line);
    border-radius: 12px;
    padding: 16px;
}
.readiness-cards strong {
    display: block;
    margin: 8px 0;
    font-size: 18px;
}
.management-panel code {
    overflow-wrap: anywhere;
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
