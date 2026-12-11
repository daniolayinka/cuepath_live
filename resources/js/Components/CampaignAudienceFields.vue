<script setup>
import { computed } from "vue";
const props = defineProps({
    modelValue: Object,
    planOptions: Array,
    campaignOptions: Array,
});
const emit = defineEmits(["update:modelValue"]);
const labels = {
    any: "All eligible customers",
    active_paid: "Active Paid subscribers",
    renewal_due: "Renewal due within 7 days",
    expired_1_7: "Expired within 7 days",
    expired_8_30: "Expired 8–30 days ago",
    expired_30_plus: "Expired over 30 days ago",
    free: "Free workspace owners",
    abandoned_checkout: "Incomplete checkout · at least 24 hours",
    onboarding: "Incomplete onboarding",
};
function update(key, value) {
    emit("update:modelValue", { ...props.modelValue, [key]: value });
}
const tags = computed({
    get: () => (props.modelValue.tags_any || []).join(", "),
    set: (value) =>
        update(
            "tags_any",
            value
                .split(",")
                .map((tag) => tag.trim().toLowerCase())
                .filter(Boolean),
        ),
});
const ids = computed({
    get: () => (props.modelValue.user_ids || []).join(", "),
    set: (value) =>
        update(
            "user_ids",
            value
                .split(",")
                .map((id) => Number(id.trim()))
                .filter((id) => Number.isInteger(id) && id > 0),
        ),
});
</script>
<template>
    <div class="audience-fields">
        <div class="audience-grid">
            <label
                >Subscription segment<select
                    :value="modelValue.subscription"
                    @change="update('subscription', $event.target.value)"
                >
                    <option
                        v-for="(label, value) in labels"
                        :key="value"
                        :value="value"
                    >
                        {{ label }}
                    </option>
                </select></label
            ><label
                >Recorded studio activity<select
                    :value="modelValue.activity"
                    @change="update('activity', $event.target.value)"
                >
                    <option value="any">Any activity</option>
                    <option value="active_30">
                        Used studio within 30 days
                    </option>
                    <option value="inactive_30">
                        Inactive for 30 days · tracking coverage required
                    </option>
                </select></label
            ><label
                >Workspace role<select
                    :value="modelValue.workspace_role"
                    @change="update('workspace_role', $event.target.value)"
                >
                    <option value="owners">Workspace owners</option>
                    <option value="members">Team members</option>
                    <option value="all">Owners and members</option>
                </select></label
            ><label
                >Past campaign engagement<select
                    :value="modelValue.engagement"
                    @change="update('engagement', $event.target.value)"
                >
                    <option value="any">Any engagement</option>
                    <option value="clicked">Recorded a click</option>
                    <option value="recorded_open">
                        Recorded an open signal
                    </option>
                    <option value="no_recorded_engagement">
                        Accepted, no recorded open or click
                    </option>
                </select></label
            ><label v-if="modelValue.engagement !== 'any'"
                >Engagement campaign<select
                    :value="modelValue.engagement_campaign_id"
                    required
                    @change="
                        update(
                            'engagement_campaign_id',
                            Number($event.target.value),
                        )
                    "
                >
                    <option :value="null">Select campaign</option>
                    <option
                        v-for="campaign in campaignOptions"
                        :key="campaign.id"
                        :value="campaign.id"
                    >
                        {{ campaign.name }}
                    </option>
                </select></label
            ><label
                >Match any customer tag<input
                    v-model.lazy="tags"
                    placeholder="church, education, events" /></label
            ><label
                >Restrict to account IDs (optional)<input
                    v-model.lazy="ids"
                    placeholder="12, 25, 38"
            /></label>
        </div>
        <fieldset>
            <legend>Plans · leave empty for any plan</legend>
            <label
                v-for="plan in planOptions"
                :key="plan.slug"
                class="audience-check"
                ><input
                    type="checkbox"
                    :value="plan.slug"
                    :checked="modelValue.plan_slugs?.includes(plan.slug)"
                    @change="
                        update(
                            'plan_slugs',
                            $event.target.checked
                                ? [...modelValue.plan_slugs, plan.slug]
                                : modelValue.plan_slugs.filter(
                                      (slug) => slug !== plan.slug,
                                  ),
                        )
                    "
                />{{ plan.name }}</label
            >
        </fieldset>
        <p class="audience-help">
            Filters combine. Staff, suspended accounts/workspaces, unverified
            addresses, opt-outs and suppressed addresses are always excluded.
            Billing segments normally target owners. Inactivity is not inferred
            before 30 days of tracking coverage.
        </p>
    </div>
</template>
<style scoped>
.audience-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}
label,
legend {
    display: block;
    font-size: 12px;
    font-weight: 700;
    margin: 12px 0 8px;
}
input:not([type="checkbox"]),
select {
    display: block;
    width: 100%;
    min-width: 0;
    margin-top: 8px;
    padding: 10px;
    border: 1px solid var(--line);
    border-radius: 8px;
    color: var(--ink);
    background: var(--paper);
    font-size: 13px;
    line-height: 1.7;
}
fieldset {
    border: 1px solid var(--line);
    border-radius: 9px;
    padding: 0 15px 15px;
    margin-top: 16px;
}
.audience-check {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-right: 20px;
    font-weight: 500;
}
.audience-help {
    margin-top: 18px;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.8;
}
input:focus-visible,
select:focus-visible {
    outline: 3px solid #8b87ea;
    outline-offset: 3px;
}
@media (max-width: 600px) {
    .audience-grid {
        grid-template-columns: 1fr;
        gap: 4px;
    }
}
</style>
