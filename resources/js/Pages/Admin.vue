<script setup>
import { Head, Link, useForm } from "@inertiajs/vue3";
import { computed } from "vue";
import {
    LayoutDashboard,
    Users,
    CreditCard,
    ScrollText,
    ArrowUpRight,
    ShieldCheck,
    FileText,
    MessageCircle,
    BookOpen,
} from "lucide-vue-next";
import BrandLogo from "../Components/BrandLogo.vue";
import AdminAppearance from "../Components/AdminAppearance.vue";
import { useAdminTheme } from "../lib/admin-theme";
const props = defineProps({
    section: String,
    navigation: Array,
    staffRole: String,
    urls: Object,
    overview: Object,
    reportingPeriod: String,
    records: Object,
    search: String,
    status: String,
});
const searchForm = useForm({ search: props.search || "" });
const logout = useForm({});
const verification = useForm({ reason: "" });
const theme = useAdminTheme();
const icons = {
    overview: LayoutDashboard,
    accounts: Users,
    staff: ShieldCheck,
    payments: CreditCard,
    audit: ScrollText,
    plans: CreditCard,
    marketing: Users,
    campaigns: ScrollText,
    operations: LayoutDashboard,
    "content.pages": FileText,
    "content.faqs": MessageCircle,
    "content.posts": BookOpen,
};
const title = computed(
    () =>
        props.navigation.find((item) => item.section === props.section)
            ?.label || "Overview",
);
const date = (value) =>
    value
        ? new Date(value).toLocaleDateString("en-NG", { dateStyle: "medium" })
        : "—";
const money = (value, currency = "NGN") =>
    new Intl.NumberFormat("en-NG", { style: "currency", currency }).format(
        value / 100,
    );
const storage = (value) => `${(Number(value || 0) / 1e9).toFixed(2)} GB`;
const metrics = computed(() =>
    props.overview
        ? [
              ["Workspaces", props.overview.workspaces],
              ["Team members", props.overview.members],
              ["Active Paid workspaces", props.overview.active_paid_workspaces],
              [
                  "Complimentary workspaces",
                  props.overview.complimentary_workspaces,
              ],
              ["Stored media", storage(props.overview.storage_bytes)],
              ["Failed media records", props.overview.failed_media],
              ["Failed queue jobs", props.overview.failed_jobs],
              ...(props.overview.live_receipts_kobo !== undefined
                  ? [
                        [
                            "Verified live receipts this month",
                            money(props.overview.live_receipts_kobo),
                        ],
                        [
                            "Pending live payments · all time",
                            props.overview.pending_live_payments,
                        ],
                        [
                            "Failed live checkouts · all time",
                            props.overview.failed_live_checkouts,
                        ],
                    ]
                  : []),
          ]
        : [],
);
const details = (value) =>
    typeof value === "string" ? value : JSON.stringify(value);
</script>

<template>
    <main
        class="admin-page"
        :class="{
            'dark-mode': theme === 'dark',
            'aurora-mode': theme === 'aurora',
        }"
    >
        <Head :title="`${title} · CuePath Admin`"
            ><meta name="robots" content="noindex, nofollow"
        /></Head>
        <aside class="sidebar">
            <a :href="navigation[0].url" class="brand"
                ><BrandLogo /><span
                    >CuePath<small>ADMINISTRATION</small></span
                ></a
            >
            <nav aria-label="Admin navigation">
                <Link
                    v-for="item in navigation"
                    :key="item.section"
                    :href="item.url"
                    :aria-current="
                        section === item.section ? 'page' : undefined
                    "
                    :class="{ selected: section === item.section }"
                    ><component :is="icons[item.section]" :size="19" />{{
                        item.label
                    }}</Link
                >
            </nav>
            <div class="sidebar-footer">
                <p><ShieldCheck :size="16" />{{ staffRole }}</p>
                <a :href="urls.studio"
                    >Open studio <ArrowUpRight :size="16"
                /></a>
                <form @submit.prevent="logout.post(urls.logout)">
                    <button :disabled="logout.processing">Sign out</button>
                </form>
            </div>
        </aside>
        <section class="content" aria-labelledby="admin-title">
            <header>
                <div>
                    <p class="eyebrow">PLATFORM MANAGEMENT</p>
                    <h1 id="admin-title">{{ title }}</h1>
                </div>
                <div class="header-actions">
                    <span class="read-only">{{
                        section === "payments"
                            ? "Provider verification"
                            : section === "accounts"
                              ? "Account directory"
                              : section === "audit"
                                ? "Audit records"
                                : "Operational overview"
                    }}</span><AdminAppearance v-model="theme" />
                </div>
            </header>
            <p v-if="status" role="status" class="note">{{ status }}</p>
            <template v-if="section === 'overview'">
                <p class="intro">A view of CuePath accounts and operations.</p>
                <div v-if="overview" class="metrics">
                    <article v-for="[label, value] in metrics" :key="label">
                        <p>{{ label }}</p>
                        <strong>{{ value }}</strong>
                    </article>
                </div>
                <article v-else class="empty">
                    <h2>Your editorial workspace is ready</h2>
                    <p>
                        Your staff access is ready. Page, FAQ and blog
                        management will be added in the next phase.
                    </p>
                </article>
                <article v-if="overview" class="note">
                    <h2>Reading these figures</h2>
                    <p>
                        Paid workspaces have an active account and a future
                        access expiry. Storage is the sum of recorded R2 media
                        sizes.
                    </p>
                    <p v-if="overview.live_receipts_kobo !== undefined">
                        Receipts cover {{ reportingPeriod }}. Only recorded,
                        verified NGN payments in the live environment are
                        included. Sandbox and private test checkouts are
                        excluded.
                    </p>
                    <p>
                        Failed media records and failed queue jobs are separate
                        indicators. They do not capture every document
                        conversion error.
                    </p>
                </article>
            </template>
            <template v-else>
                <form
                    v-if="section === 'accounts'"
                    class="search"
                    @submit.prevent="
                        searchForm.search.includes('@')
                            ? searchForm.post(urls.lookup)
                            : searchForm.get(urls.accounts)
                    "
                >
                    <Link
                        v-if="
                            navigation.some((item) => item.section === 'staff')
                        "
                        :href="
                            navigation.find((item) => item.section === 'staff')
                                .url + '#add-staff'
                        "
                        >Add staff</Link
                    >
                    <label for="account-search">Find an account</label>
                    <div>
                        <input
                            id="account-search"
                            v-model="searchForm.search"
                            type="search"
                            maxlength="100"
                            placeholder="Name or email"
                        /><button :disabled="searchForm.processing">
                            Search</button
                        ><Link v-if="search" :href="urls.accounts">Clear</Link>
                    </div>
                    <p v-if="searchForm.errors.search" role="alert">
                        {{ searchForm.errors.search }}
                    </p>
                </form>
                <p v-if="section === 'payments'" class="intro">
                    Recorded payment outcomes, including sandbox and test
                    transactions. Provider verification controls payment status.
                </p>
                <p v-if="section === 'audit'" class="intro">
                    Staff activity and server-side access changes. Console
                    changes include their recorded reason.
                </p>
                <label
                    v-if="section === 'payments'"
                    style="display: block; margin: 20px 0"
                    >Reason for a provider recheck<input
                        v-model="verification.reason"
                        minlength="5"
                        maxlength="500"
                        placeholder="Explain why you are rechecking a payment"
                        style="
                            display: block;
                            width: 100%;
                            padding: 12px;
                            border: 1px solid #8990aa;
                            border-radius: 8px;
                            background: transparent;
                            color: inherit;
                        "
                /></label>
                <p
                    v-for="(error, key) in verification.errors"
                    :key="key"
                    role="alert"
                >
                    {{ error }}
                </p>
                <div
                    class="table-wrap"
                    tabindex="0"
                    :aria-label="`${title} table; scroll horizontally on small screens`"
                >
                    <table v-if="section === 'accounts'">
                        <caption class="sr-only">
                            Accounts and workspace access
                        </caption>
                        <thead>
                            <tr>
                                <th>Account</th>
                                <th>Workspace</th>
                                <th>Status</th>
                                <th>Access expiry</th>
                                <th>Members / storage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="account in records.data"
                                :key="account.id"
                            >
                                <td>
                                    <Link :href="account.manage_url"
                                        ><strong>{{
                                            account.name
                                        }}</strong></Link
                                    ><small>{{ account.email }}</small
                                    ><small>#{{ account.id }}</small>
                                </td>
                                <td>
                                    {{
                                        account.account_owner_id
                                            ? `Member of #${account.account_owner_id}`
                                            : "Owner"
                                    }}
                                </td>
                                <td>
                                    <span class="badge">{{
                                        account.is_active
                                            ? "Active"
                                            : "Inactive"
                                    }}</span><small>{{
                                        account.email_verified_at
                                            ? "Email verified"
                                            : "Email unverified"
                                    }}</small>
                                </td>
                                <td>{{ date(account.paid_until) }}</td>
                                <td>
                                    {{
                                        account.account_owner_id
                                            ? "Managed by owner"
                                            : `${account.active_members} active members · ${storage(account.storage_bytes)}`
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <table v-else-if="section === 'payments'">
                        <caption class="sr-only">
                            Recorded transactions
                        </caption>
                        <thead>
                            <tr>
                                <th>Reference / account</th>
                                <th>Amount</th>
                                <th>Environment</th>
                                <th>Status</th>
                                <th>Recorded / paid</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="payment in records.data"
                                :key="payment.reference"
                            >
                                <td>
                                    <span class="reference">{{
                                        payment.reference
                                    }}</span><small
                                        >Account #{{ payment.user_id }} ·
                                        {{ payment.interval }}</small
                                    >
                                </td>
                                <td>
                                    {{
                                        money(payment.amount, payment.currency)
                                    }}
                                </td>
                                <td>
                                    {{ payment.environment
                                    }}<small v-if="payment.interval === 'test'"
                                        >Private test checkout</small
                                    >
                                </td>
                                <td>
                                    <span class="badge">{{
                                        payment.status
                                    }}</span>
                                </td>
                                <td>
                                    {{ date(payment.created_at)
                                    }}<small
                                        >Paid:
                                        {{ date(payment.paid_at) }}</small
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <table v-else>
                        <caption class="sr-only">
                            Staff audit history
                        </caption>
                        <thead>
                            <tr>
                                <th>When</th>
                                <th>Actor / target</th>
                                <th>Action</th>
                                <th>Result</th>
                                <th>Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="event in records.data" :key="event.id">
                                <td>
                                    {{ date(event.created_at)
                                    }}<small>{{ event.created_at }}</small>
                                </td>
                                <td>
                                    {{
                                        event.actor_id
                                            ? `Staff #${event.actor_id}`
                                            : "Server console"
                                    }}<small v-if="event.target_user_id"
                                        >Target #{{
                                            event.target_user_id
                                        }}</small
                                    >
                                </td>
                                <td>{{ event.action }}</td>
                                <td>{{ event.result }}</td>
                                <td class="details">
                                    {{ details(event.details) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-if="!records.data.length" class="empty">
                        No records found.
                    </p>
                </div>
                <nav class="pagination" aria-label="Pagination">
                    <span
                        >{{ records.total }} records · page
                        {{ records.current_page }} of
                        {{ records.last_page }}</span
                    >
                    <div>
                        <Link
                            v-if="records.prev_page_url"
                            :href="records.prev_page_url"
                            rel="prev"
                            >Previous</Link
                        ><Link
                            v-if="records.next_page_url"
                            :href="records.next_page_url"
                            rel="next"
                            >Next</Link
                        >
                    </div>
                </nav>
            </template>
        </section>
    </main>
</template>

<style scoped>
.admin-page {
    --paper: #fff;
    --ink: #1a2039;
    --muted: #626b83;
    --line: #e1e4ee;
    --back: #f3f4fa;
    --sidebar: #fff;
    --sidebar-ink: #35405f;
    --selected-ink: #26370a;
    --selected-back: #eaf1d2;
    min-height: 100vh;
    background: var(--back);
    color: var(--ink);
    display: grid;
    grid-template-columns: 240px minmax(0, 1fr);
    font-family: "Plus Jakarta Sans", Arial, sans-serif;
}
.admin-page.dark-mode {
    --paper: #1b223a;
    --ink: #f1f3ff;
    --muted: #b4bed6;
    --line: #343c58;
    --back: #11162a;
    --sidebar: #171d35;
    --sidebar-ink: #c2c9e3;
    --selected-ink: #e2f6a1;
    --selected-back: #d4ef5515;
}
.admin-page.aurora-mode {
    --paper: #f8fbff;
    --ink: #0f2b6a;
    --muted: #40577f;
    --line: #afbddc;
    --back: #eaf0f9;
    --sidebar: #dfe8f8;
    --sidebar-ink: #0f2b6a;
    --selected-ink: #172e5e;
    --selected-back: #d4e477;
}
.header-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 12px;
}

.sidebar {
    background: var(--sidebar);
    color: var(--sidebar-ink);
    border-right: 1px solid var(--line);
    padding: 32px 22px;
    display: flex;
    flex-direction: column;
    gap: 40px;
    min-height: 100vh;
}
a {
    color: inherit;
    text-decoration: none;
}
.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    font:
        700 25px "CuePath Display",
        sans-serif;
}
.brand :deep(svg) {
    width: 40px;
    height: 40px;
}
small {
    display: block;
    font-size: 11px;
    line-height: 1.6;
    color: var(--muted);
    margin-top: 5px;
}
.brand small {
    font:
        700 9px Arial,
        sans-serif;
    letter-spacing: 0.16em;
    color: var(--sidebar-ink);
}
.sidebar nav {
    display: grid;
    gap: 8px;
}
.sidebar nav a {
    display: flex;
    gap: 12px;
    align-items: center;
    padding: 13px;
    border-radius: 10px;
    font-size: 13px;
    color: var(--sidebar-ink);
}
.sidebar nav a.selected {
    color: var(--selected-ink);
    background: var(--selected-back);
}
.sidebar-footer {
    margin-top: auto;
    font-size: 12px;
    display: grid;
    gap: 20px;
    color: var(--sidebar-ink);
}
.sidebar-footer p,
.sidebar-footer a {
    display: flex;
    align-items: center;
    gap: 8px;
}
.sidebar-footer p {
    text-transform: capitalize;
}
.sidebar-footer button {
    background: transparent;
    color: inherit;
    border: 1px solid #626b83;
}
.content {
    padding: 48px clamp(20px, 4vw, 64px);
    max-width: 1600px;
    width: 100%;
}
header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 28px;
}
.eyebrow {
    font-size: 10px;
    letter-spacing: 0.18em;
    font-weight: 800;
    color: var(--muted);
}
h1 {
    font:
        700 clamp(28px, 3vw, 40px)/1.25 "CuePath Display",
        sans-serif;
    margin: 10px 0 0;
}
h2 {
    font-size: 16px;
    margin: 0 0 14px;
}
.read-only {
    border: 1px solid var(--line);
    border-radius: 30px;
    padding: 9px 12px;
    font-size: 11px;
    white-space: nowrap;
}
.intro {
    color: var(--muted);
    font-size: 14px;
    line-height: 1.8;
    margin-bottom: 24px;
}
.metrics {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
}
.metrics article,
.note,
.empty {
    border: 1px solid var(--line);
    border-radius: 16px;
    background: var(--paper);
    padding: 24px;
}
.metrics p {
    font-size: 12px;
    color: var(--muted);
    margin: 0 0 16px;
}
.metrics strong {
    font-size: clamp(24px, 2.4vw, 34px);
    letter-spacing: -0.04em;
}
.note {
    margin-top: 24px;
}
.note p,
.empty p {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.8;
}
.search {
    margin-bottom: 24px;
}
.search label {
    display: block;
    font-weight: 700;
    font-size: 13px;
    margin-bottom: 10px;
}
.search > div {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}
input {
    border: 1px solid var(--line);
    border-radius: 9px;
    padding: 12px;
    color: var(--ink);
    background: var(--paper);
    width: min(100%, 360px);
}
button {
    padding: var(--cuepath-button-padding, 8px 16px);
    border: 0;
    border-radius: var(--cuepath-button-radius, 5px);
    background: #d4ef55;
    color: #171d35;
    font-weight: var(--cuepath-button-font-weight-primary, 700);
    cursor: pointer;
    font-size: var(--cuepath-button-font-size, 12px);
    min-height: var(--cuepath-button-height, 36px);
    box-sizing: border-box;
}
button:disabled {
    opacity: 0.6;
    cursor: wait;
}
.table-wrap {
    overflow-x: auto;
    border: 1px solid var(--line);
    border-radius: 14px;
    background: var(--paper);
}
table {
    border-collapse: collapse;
    width: 100%;
    text-align: left;
    font-size: 12px;
}
th {
    color: var(--muted);
    font-size: 10px;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    background: var(--back);
}
th,
td {
    padding: 18px;
    border-bottom: 1px solid var(--line);
    vertical-align: top;
    line-height: 1.6;
}
tbody tr:last-child td {
    border-bottom: 0;
}
td strong {
    font-size: 13px;
}
.badge {
    display: inline-block;
    border: 1px solid var(--line);
    padding: 3px 8px;
    border-radius: 20px;
    font-size: 10px;
}
.reference {
    font-family: monospace;
    overflow-wrap: anywhere;
}
.details {
    max-width: 320px;
    min-width: 180px;
    overflow-wrap: anywhere;
}
.pagination {
    display: flex;
    justify-content: space-between;
    gap: 20px;
    font-size: 12px;
    color: var(--muted);
    margin-top: 20px;
}
.pagination div {
    display: flex;
    gap: 20px;
}
a:focus-visible,
button:focus-visible,
input:focus-visible,
.table-wrap:focus-visible {
    outline: 3px solid #8b87ea;
    outline-offset: 3px;
}
@media (max-width: 1000px) {
    .metrics {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .admin-page {
        grid-template-columns: 200px minmax(0, 1fr);
    }
    .sidebar {
        padding: 24px 14px;
    }
}
@media (max-width: 680px) {
    .admin-page {
        display: block;
    }
    .sidebar {
        min-height: auto;
        padding: 20px;
        gap: 24px;
    }
    .sidebar nav {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 4px;
    }
    .sidebar-footer {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 18px;
    }
    .content {
        padding: 28px 18px;
    }
    .metrics {
        gap: 10px;
    }
    .metrics article {
        padding: 18px;
    }
    header {
        flex-wrap: wrap;
        align-items: flex-start;
    }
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
