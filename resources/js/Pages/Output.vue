<script setup>
import GraphicStage from "../Components/GraphicStage.vue";
import { useLiveFeed } from "../lib/feed";
const props = defineProps({ token: String, settings: Object, initial: Object });
const { state, clockOffset } = useLiveFeed(
    `/output/${props.token}/state`,
    props.token,
    props.settings,
    props.initial,
);
document.documentElement.classList.add("obs-document");
</script>
<template>
    <main class="obs-output">
        <GraphicStage
            :audio="state?.audio"

            :output-token="token"
            :snapshot="state?.snapshot"
            :logo-overlay="state?.logo_overlay"
                :ticker="state?.ticker"
            :background="state?.background"
            :prepared="state?.prepared_media"
            :quiet="false"
            :clock-offset="clockOffset"
            :revision="state?.revision"
            :fade="state?.fade_ms ?? 300"
            :reduced="state?.reduced_motion"
            output
        />
    </main>
</template>
