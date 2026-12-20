<script setup>
import { ref, onMounted, onUnmounted } from "vue";
import { Head } from "@inertiajs/vue3";
import { Maximize } from "lucide-vue-next";
import GraphicStage from "../Components/GraphicStage.vue";
import { useLiveFeed } from "../lib/feed";
const props = defineProps({ token: String, settings: Object, initial: Object });
const { state, revoked, clockOffset } = useLiveFeed(
    `/output/${props.token}/state`,
    props.token,
    props.settings,
    props.initial,
);
const screen = ref(null),
    fullscreen = ref(false),
    error = ref("");
function updateFullscreen() {
    fullscreen.value = document.fullscreenElement === screen.value;
}
async function enterFullscreen() {
    error.value = "";
    if (revoked.value || fullscreen.value) return;
    try {
        if (!screen.value.requestFullscreen)
            throw new Error(
                "Use your browser’s fullscreen command to present this window.",
            );
        await screen.value.requestFullscreen({ navigationUI: "hide" });
    } catch (e) {
        error.value =
            e.message ||
            "Fullscreen could not start. Use your browser’s fullscreen command.";
    }
}
onMounted(() => {
    document.documentElement.classList.add(
        "obs-document",
        "projector-document",
    );
    document.addEventListener("fullscreenchange", updateFullscreen);
});
onUnmounted(() => {
    document.documentElement.classList.remove(
        "obs-document",
        "projector-document",
    );
    document.removeEventListener("fullscreenchange", updateFullscreen);
});
</script>
<template>
    <main class="projector-page">
        <Head title="Projector" />
        <div ref="screen" class="projector-screen" @dblclick="enterFullscreen">
            <GraphicStage
                :audio="state?.audio"
                :output-token="token"
                :snapshot="state?.snapshot"
                :logo-overlay="state?.logo_overlay"
                :ticker="state?.ticker"
                :background="state?.background"
                :prepared="state?.prepared_media"
                :quiet="true"
                :clock-offset="clockOffset"
                :revision="state?.revision"
                :fade="state?.fade_ms ?? 300"
                :reduced="state?.reduced_motion"
                output
            />
        </div>
        <div v-if="!fullscreen" class="projector-controls">
            <p v-if="revoked">This output link has expired.</p>
            <template v-else
                ><span
                    >Move this window to the projector display · Double-click
                    the screen to enter fullscreen · Esc to exit.</span
                ><button @click="enterFullscreen">
                    <Maximize :size="18" />Enter fullscreen
                </button></template
            >
            <p v-if="error" role="alert">{{ error }}</p>
        </div>
    </main>
</template>
<style scoped>
.projector-page,
.projector-screen {
    position: fixed;
    inset: 0;
    background: #000;
    color: #fff;
}
.projector-screen .graphic-stage {
    width: 100%;
    height: 100%;
    aspect-ratio: auto;
}
.projector-controls {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 16px;
    height: 38px;
    padding: 0 14px;
    background: #000c;
    font-size: 12px;
    white-space: nowrap;
    overflow-x: auto;
}
.projector-controls button {
    display: flex;
    align-items: center;
    gap: 8px;
    background: white;
    color: #172239;
    padding: 5px 9px;
    border-radius: 6px;
    font-weight: 600;
    flex: none;
}
.projector-controls p {
    margin: 0;
}
</style>
