<script setup>
import OpenInCompanion from "./OpenInCompanion.vue";
import ProductionControls from "./ProductionControls.vue";
import StudioLiveFeatures from "./StudioLiveFeatures.vue";
import { computed } from "vue";
const props = defineProps({ kind: String, plan: Object, lostCameraAccess: Boolean });
const sections = {
    lower_third: ["Lower thirds", "studio-lower-thirds.jpg"],
    excerpt: ["Excerpts", "studio-excerpts.jpg"],
    song: ["Songs", "landing/studio-songs.webp"],
    ticker: ["Ticker", "landing/output-excerpt.webp"],
    live_input: ["Studio Live", "studio-live-input-preview.png"],
    transcribe: ["Transcribe", "landing/studio-transcription.jpg"],
    video: ["Video", "landing/studio-media.jpg"],
    file: ["Files", "studio-documents.jpg"],
};
const section = computed(() => sections[props.kind]);
</script>

<template>
    <section class="workspace locked-section">
        <article class="panel locked-content" v-if="section">
            <OpenInCompanion />
            <ProductionControls />
            <header>
                <h2>{{ section[0] }}</h2>
                <a v-if="kind !== 'live_input' && plan?.is_owner" class="primary" href="/billing">Upgrade plan</a>
            </header>
            <template v-if="kind === 'live_input'">
                <p v-if="plan?.studio_live?.beta">Optional add-on · ₦0 · Beta Features</p>
                <p>Bring remote cameras and capture cards into Studio.</p>
                <StudioLiveFeatures />
                <p v-if="plan?.plan === 'free'">Studio is required before you can add Studio Live.</p>
                <p v-else-if="!plan?.studio_live?.can_manage && plan?.is_owner">Review your Studio plan to check camera eligibility.</p>
                <p role="status">{{ lostCameraAccess ? "Camera access has ended." : "Camera inputs are unavailable." }} Any saved cameras are kept.</p>
                <p v-if="!plan?.is_owner">Your workspace owner manages Studio Live.</p>
                <p v-else-if="plan.plan === 'free'"><a class="primary" href="/billing">View Studio plans</a></p>
                <p v-else><a class="primary" href="/billing#studio-live">{{ plan.studio_live?.can_manage && plan.studio_live?.beta ? "Add Studio Live" : "Review plan" }}</a></p>
            </template>
            <p v-if="kind === 'live_input'" class="preview-caption"><strong>Preview only</strong></p>
            <img
                :src="'/marketing/' + section[1]"
                :alt="section[0] + ' production preview'"
            />
        </article>
        <article v-else class="panel locked-content">
            <OpenInCompanion />
            <ProductionControls />
            <header><h2>Bible is currently unavailable</h2></header>
        </article>
    </section>
</template>

<style scoped>
.locked-content {
    grid-column: 1 / -1;
    padding: 1rem;
    overflow: auto;
}
header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1rem;
}
.preview-caption {
    margin-block-start: 1rem;
}
img {
    display: block;
    max-width: 100%;
    max-height: 65vh;
    object-fit: contain;
    margin: auto;
}
</style>
