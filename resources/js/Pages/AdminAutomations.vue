<script setup>
import { computed, ref, watch } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import AdminShell from "../Components/AdminShell.vue";
const props = defineProps({
    canManageRules: Boolean,
    navigation: Array,
    staffRole: String,
    urls: Object,
    rules: Array,
    types: Object,
    status: String,
    saveUrl: String,
    campaignUrl: String,
});
const selected = ref(null);
const enabled = computed(() =>
    Boolean(props.rules.find((rule) => rule.id === selected.value)?.enabled),
);
const defaults = () => ({
    name: "",
    trigger: "welcome",
    subject: "",
    preheader: "",
    body: "",
    version: 0,
    reason: "",
});
const form = useForm(defaults());
const action = useForm({ action: "enable", version: 0, reason: "" });
function edit(rule) {
    selected.value = rule?.id || null;
    form.defaults(
        rule
            ? {
                  name: rule.name,
                  trigger: rule.trigger,
                  ...rule.template,
                  version: rule.version,
                  reason: "",
              }
            : defaults(),
    );
    form.reset();
    form.clearErrors();
    action.clearErrors();
    action.reason = "";
    action.version = rule?.version || 0;
}
watch(
    () => props.rules,
    () => {
        const rule = props.rules.find((item) => item.id === selected.value);
        if (rule) edit(rule);
    },
);
function save() {
    const options = {
        preserveScroll: true,
        onSuccess: () =>
            edit(props.rules.find((item) => item.trigger === form.trigger)),
    };
    selected.value
        ? form.put(props.saveUrl + "/" + selected.value, options)
        : form.post(props.saveUrl, options);
}
function act(value) {
    action.action = value;
    action.post(props.saveUrl + "/" + selected.value + "/action", {
        preserveScroll: true,
    });
}
</script>
<template>
    <AdminShell
        :navigation="navigation"
        :staff-role="staffRole"
        :urls="urls"
        section="marketing"
        title="Automated reminders"
        :badge="canManageRules ? 'Manager approval' : 'View reminders'"
    >
        <p v-if="status" role="status" class="notice">{{ status }}</p>
        <p class="intro">
            Create and preview a reminder, then explicitly enable it. Enabled
            rules automatically select eligible customers every five minutes.
            Each trigger is sent once per customer and subscription or activity
            period. Consent, current account state and contact cooldown are
            checked again before sending.
        </p>
        <div class="toolbar">
            <Link :href="urls.marketing">← Customer journey</Link
            ><Link :href="urls.operations">Check email readiness →</Link
            ><button v-if="canManageRules" type="button" @click="edit(null)">
                Create reminder
            </button>
        </div>
        <section class="panel">
            <h2>Reminder rules</h2>
            <p v-if="!rules.length">
                No rules yet. New reminders start paused.
            </p>
            <article v-for="rule in rules" :key="rule.id" class="rule-row">
                <div>
                    <strong>{{ rule.name }}</strong>
                    <p>
                        {{ types[rule.trigger] }} ·
                        {{ rule.enabled ? "Enabled" : "Paused" }}
                    </p>
                    <small
                        >{{ rule.recipient_count }} reviewed recipients ·
                        {{ rule.campaign_count }} campaign batches</small
                    >
                </div>
                <div class="toolbar">
                    <button
                        v-if="canManageRules"
                        type="button"
                        @click="edit(rule)"
                    >
                        Edit {{ rule.name }}</button
                    ><Link
                        v-if="rule.latest_campaign_id"
                        :href="campaignUrl + '/' + rule.latest_campaign_id"
                        >Latest report →</Link
                    >
                </div>
            </article>
        </section>
        <form v-if="canManageRules" class="panel" @submit.prevent="save">
            <h2>{{ selected ? "Edit reminder" : "Create reminder" }}</h2>
            <div class="grid">
                <label
                    >Reminder name<input
                        v-model="form.name"
                        required
                        maxlength="150" /></label
                ><label
                    >Trigger<select
                        v-model="form.trigger"
                        :disabled="Boolean(selected)"
                    >
                        <option
                            v-for="(label, type) in types"
                            :key="type"
                            :value="type"
                        >
                            {{ label }}
                        </option>
                    </select></label
                >
            </div>
            <label
                >Email subject<input
                    v-model="form.subject"
                    required
                    maxlength="200"
            /></label>
            <label
                >Email preview text<input
                    v-model="form.preheader"
                    maxlength="250"
            /></label>
            <label
                >Reminder body<textarea
                    v-model="form.body"
                    required
                    minlength="10"
                    maxlength="5000"
                    rows="8"
                ></textarea>
            </label>
            <p class="help">
                Write plain text. <code v-pre>{{ name }}</code> inserts the
                recipient's name. A link to the workspace, onboarding or
                subscription page is appended automatically. Interactive embeds
                are available in individual campaigns.
            </p>
            <label
                >Reason for this change<textarea
                    v-model="form.reason"
                    required
                    minlength="5"
                    maxlength="500"
                    rows="2"
                ></textarea>
            </label>
            <p
                v-for="(error, key) in form.errors"
                :key="key"
                role="alert"
                class="error"
            >
                {{ error }}
            </p>
            <button :disabled="form.processing">Save paused reminder</button>
        </form>
        <section v-if="selected" class="panel">
            <h2>Preview and approval</h2>
            <p>
                Saving changes pauses the rule and cancels pending messages from
                its previous version. Enabling authorises ongoing sends to
                currently eligible customers. Pausing cannot recall emails
                already transmitted.
            </p>
            <a
                :href="saveUrl + '/' + selected + '/preview'"
                target="_blank"
                rel="noopener"
                >Preview saved reminder ↗</a
            >
            <label
                >Reason for enabling or pausing<textarea
                    v-model="action.reason"
                    required
                    minlength="5"
                    maxlength="500"
                    rows="2"
                ></textarea>
            </label>
            <p
                v-for="(error, key) in action.errors"
                :key="key"
                role="alert"
                class="error"
            >
                {{ error }}
            </p>
            <div class="toolbar">
                <button
                    type="button"
                    :disabled="
                        enabled ||
                        form.isDirty ||
                        action.processing ||
                        action.reason.trim().length < 5
                    "
                    @click="act('enable')"
                >
                    Enable automatic sending</button
                ><button
                    type="button"
                    class="secondary"
                    :disabled="
                        !enabled ||
                        action.processing ||
                        action.reason.trim().length < 5
                    "
                    @click="act('pause')"
                >
                    Pause reminder
                </button>
            </div>
            <p class="help">
                Existing customers inside the trigger window may be selected
                when you enable a rule. Staff, unverified or suspended accounts,
                opt-outs and suppressed addresses are excluded. Re-engagement
                requires at least 30 days of tracking coverage.
            </p>
        </section>
    </AdminShell>
</template>
<style scoped>
.intro,
.help,
.panel p {
    color: var(--muted);
    line-height: 1.75;
}
.notice,
.panel {
    padding: 24px;
    border: 1px solid var(--line);
    border-radius: 16px;
    background: var(--paper);
    margin-bottom: 24px;
}
.notice {
    background: #8b87ea18;
}
.panel h2 {
    margin-top: 0;
    font-size: 18px;
}
.toolbar,
.rule-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin: 18px 0;
}
.rule-row {
    justify-content: space-between;
    padding: 14px 0;
    border-bottom: 1px solid var(--line);
}
.rule-row p {
    margin: 5px 0;
}
a {
    color: inherit;
}
.grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}
label {
    display: grid;
    gap: 9px;
    margin: 18px 0;
    font-size: 13px;
    font-weight: 700;
}
input,
select,
textarea {
    padding: 12px;
    width: 100%;
    border: 1px solid var(--line);
    border-radius: 9px;
    background: var(--paper);
    color: var(--ink);
    font: inherit;
}
button {
    padding: var(--cuepath-button-padding, 8px 16px);
    border: 1px solid var(--line);
    border-radius: var(--cuepath-button-radius, 5px);
    background: #d4ef55;
    color: #171c35;
    cursor: pointer;
    font-weight: var(--cuepath-button-font-weight-primary, 700);
    font-size: var(--cuepath-button-font-size, 12px);
    min-height: var(--cuepath-button-height, 36px);
    box-sizing: border-box;
}
button.secondary {
    background: var(--paper);
    color: var(--ink);
}
button:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.error {
    color: #cf404e !important;
}
.help,
small {
    font-size: 12px;
}
a:focus-visible,
button:focus-visible,
input:focus-visible,
textarea:focus-visible,
select:focus-visible {
    outline: 3px solid #8b87ea;
    outline-offset: 3px;
}
@media (max-width: 680px) {
    .grid {
        grid-template-columns: 1fr;
    }
    .panel {
        padding: 18px;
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
