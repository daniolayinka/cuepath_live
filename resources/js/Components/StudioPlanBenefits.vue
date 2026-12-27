<script setup>
import { computed } from "vue";
import sections from "../../content/landing-sections.json";
const props = defineProps({
    plan: Object,
    overrides: Object,
    summary: Boolean,
});
const defaults = Object.fromEntries(
    sections
        .find((section) => section.key === "pricing")
        .copy.map((field) => [field.key, field.default]),
);
const has = (key) => props.plan?.features?.includes(key);
const benefits = computed(() => {
    if (props.summary) {
        const summary = [];
        const label = (key) => props.overrides?.[key] ?? defaults[key];
        if (has("video")) summary.push(label("pricing_summary_camera"));
        if (has("transcribe"))
            summary.push(label("pricing_summary_transcribe"));
        const media = ["video", "song", "file"].filter(has);
        if (media.length === 3) summary.push(label("pricing_summary_media"));
        else
            for (const key of media)
                summary.push(label("pricing_short_" + key));
        if (has("companion")) summary.push(label("pricing_summary_companion"));
        if (has("team")) summary.push(label("paid_feature_team"));
        return summary;
    }
    const keys = [];
    if (has("video")) keys.push("audio");
    const graphics = ["lower_third", "excerpt", "ticker"].filter(has);
    keys.push(...(graphics.length === 3 ? ["graphics"] : graphics));
    keys.push(
        ...["transcribe", "video", "file", "song", "companion", "team"].filter(
            has,
        ),
    );
    return keys.map(
        (key) =>
            props.overrides?.["paid_feature_" + key] ??
            defaults["paid_feature_" + key],
    );
});
</script>
<template>
    <div class="studio-plan-benefits">
        <ul>
            <li v-for="benefit in benefits" :key="benefit">{{ benefit }}</li>
        </ul>
        <div v-if="plan && !summary" class="plan-details">
            <p>
                Live output link — Add your private Studio URL once as a Browser
                Source in OBS. Each cue you send live appears there.
            </p>
            <strong>Plan details</strong>
            <p v-if="plan.storage_bytes != null">
                {{
                    (plan.storage_bytes / 1e9).toLocaleString("en-NG", {
                        maximumSignificantDigits: 6,
                    })
                }}
                GB media storage
            </p>
            <p v-if="has('video')">Images, videos and slideshows</p>
            <p v-if="has('video')">
                Video playback — Preview a video and play it on cue. Audio
                playback · Coming soon — Upload and play audio tracks from your
                Studio library.
            </p>
            <p v-if="has('file')">PDF, PowerPoint and Word documents</p>
            <p v-if="has('team') && plan.additional_members != null">
                Owner + {{ plan.additional_members }} additional teammates
            </p>
            <p v-if="has('branding')">Workspace branding</p>
        </div>
    </div>
</template>
<style scoped>
.studio-plan-benefits ul {
    list-style: disc;
    padding-inline-start: 1.2em;
    margin-block: 1em;
}
.studio-plan-benefits li {
    margin-block: 0.6em;
    line-height: 1.5;
}
.plan-details {
    margin-block: 1em;
    font-size: 0.9em;
}
.plan-details p {
    margin: 0.3em 0;
}
</style>
