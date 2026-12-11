<script setup>
defineProps({ report: Object });
</script>
<template>
    <section class="funnel-panel">
        <h2>Signup-to-payment funnel · last {{ report.days }} days</h2>
        <p>
            This follows the same cohort of tracked owner signups through each
            step, in order. Later steps may still be in progress. Sandbox
            payments and complimentary grants are excluded from payment
            conversion.
        </p>
        <div class="funnel-table" tabindex="0">
            <table>
                <thead>
                    <tr>
                        <th>Step</th>
                        <th>Customers</th>
                        <th>From previous step</th>
                        <th>Not yet progressed</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="step in report.steps" :key="step.key">
                        <td>{{ step.label }}</td>
                        <td>{{ step.count }}</td>
                        <td>
                            {{
                                step.conversion_rate === null
                                    ? "—"
                                    : step.conversion_rate + "%"
                            }}
                        </td>
                        <td>{{ step.dropoff ?? "—" }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-if="!report.steps[0].count">
            No tracked signups in this period. Earlier accounts are shown in the
            lifecycle overview above, but are not backfilled into this funnel.
        </p>
        <h3>Public visit-to-signup</h3>
        <div class="visitor-metrics">
            <p>
                <strong>{{ report.visitors }}</strong> tracked browser visitors
            </p>
            <p>
                <strong>{{ report.registered_visitors }}</strong> visitors
                linked to a signup
            </p>
            <p>
                <strong>{{
                    report.visit_to_signup_rate === null
                        ? "—"
                        : report.visit_to_signup_rate + "%"
                }}</strong>
                recorded conversion
            </p>
        </div>
        <p>
            Visits use a browser identifier, not a count of unique people.
            Public signup links carry a short-lived signed handoff to the app.
            Other devices, cleared cookies and direct app signups may remain
            unlinked. These visitor counts are a separate cohort from the signup
            funnel.
        </p>
        <h3 v-if="report.sources.length">Recorded first-visit sources</h3>
        <ul v-if="report.sources.length">
            <li v-for="source in report.sources" :key="source.source">
                {{ source.source }} · {{ source.visitors }} visitors
            </li>
        </ul>
    </section>
</template>
<style scoped>
.funnel-panel {
    background: var(--paper);
    border: 1px solid var(--line);
    padding: 24px;
    border-radius: 16px;
    margin: 24px 0;
}
h2 {
    font-size: 18px;
    margin-top: 0;
}
h3 {
    font-size: 14px;
    margin-top: 24px;
}
p,
li {
    color: var(--muted);
    line-height: 1.8;
    font-size: 12px;
}
.funnel-table {
    overflow: auto;
}
table {
    width: 100%;
    min-width: 530px;
    border-collapse: collapse;
    font-size: 13px;
}
th,
td {
    padding: 14px;
    text-align: left;
    border-bottom: 1px solid var(--line);
}
th {
    color: var(--muted);
}
.visitor-metrics {
    display: flex;
    flex-wrap: wrap;
    gap: 24px;
}
strong {
    display: block;
    color: var(--ink);
    font-size: 25px;
}
</style>
