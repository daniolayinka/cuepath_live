<script setup>
import { computed, ref, onMounted, onUnmounted } from "vue";
import { Head } from "@inertiajs/vue3";
import { Maximize } from "lucide-vue-next";
import ReceiverCountdown from "../Components/ReceiverCountdown.vue";
import GraphicStage from "../Components/GraphicStage.vue";
import { useLiveFeed } from "../lib/feed";
const props = defineProps({ token: String, settings: Object, initial: Object });
const { closingAt, closed, state, revoked, clockOffset } = useLiveFeed(
    `/output/${props.token}/state`,
    props.token,
    props.settings,
    props.initial,
);
const tvDisplay = new URLSearchParams(location.search).get("display") === "1";
const projectorAudio = computed(() => ({
    ...state.value?.audio,
    main_sent: !!state.value?.audio?.projector_sent,
}));
const screen = ref(null),
    fullscreen = ref(false),
    error = ref("");
let heartbeat, launchId, displayDetails;
const destination = ref(null);
function onTarget() {
    const d = destination.value;
    if (!d) return false;
    const x = window.screenX + window.outerWidth / 2;
    const y = window.screenY + window.outerHeight / 2;
    return (
        x >= d.left &&
        x < d.left + d.width &&
        y >= d.top &&
        y < d.top + d.height
    );
}
async function place(event) {
    if (
        !window.opener ||
        event.source !== window.opener ||
        event.origin !== location.origin
    )
        return;
    if (event.data?.type !== "cuepath-projector-place" || launchId === event.data.id) return;
    launchId = event.data.id;
    destination.value = event.data.destination;
    const d = destination.value;
    error.value = "";
    if (d) {
        try {
            window.moveTo(d.left, d.top);
            window.resizeTo(d.width, d.height);
        } catch {
            /* The host may have opened a tab. */
        }
        try {
            if (
                typeof window.getScreenDetails === "function" &&
                (
                    await navigator.permissions.query({
                        name: "window-management",
                    })
                ).state === "granted"
            )
                displayDetails = await window.getScreenDetails();
        } catch {
            /* Fullscreen can still be requested from the projector button. */
        }
        if (displayDetails && event.data.id === launchId)
            await enterFullscreen(true);
    }
    reportWindow();
}
function reportWindow() {
    window.opener?.postMessage(
        {
            type: "cuepath-projector-status",
            fullscreen: fullscreen.value,
            id: launchId,
            destination: destination.value ? { ...destination.value } : null,
            onTarget: onTarget(),
        },
        location.origin,
    );
}
function updateFullscreen() {
    fullscreen.value = document.fullscreenElement === screen.value;
    reportWindow();
}
async function enterFullscreen(automatic = false) {
    error.value = "";
    if (revoked.value || (fullscreen.value && (!destination.value || onTarget()))) return;
    try {
        if (!screen.value.requestFullscreen)
            throw new Error(
                "Use your browser’s fullscreen command to present this window.",
            );
        const d = destination.value;
        let target;
        if (d && !onTarget() && typeof window.getScreenDetails === "function") {
            displayDetails ||= await window.getScreenDetails();
            target = displayDetails.screens.find(
                (s) =>
                    JSON.stringify([
                        s.label,
                        s.width,
                        s.height,
                        s.isInternal,
                    ]) === d.signature &&
                    s.availLeft === d.left &&
                    s.availTop === d.top,
            );
        }
        if (d && !target && !onTarget())
            throw Error(
                "Move this projector window to " +
                    d.label +
                    ", then enter fullscreen.",
            );
        await screen.value.requestFullscreen({
            navigationUI: "hide",
            ...(target ? { screen: target } : {}),
        });
    } catch (e) {
        if (automatic === true) return;
        error.value =
            e.message ||
            "Fullscreen could not start. Use your browser’s fullscreen command.";
    }
}
onMounted(() => {
    window.addEventListener("message", place);
    window.opener?.postMessage(
        { type: "cuepath-projector-ready" },
        location.origin,
    );
    reportWindow();
    heartbeat = setInterval(reportWindow, 3000);
    document.documentElement.classList.add(
        "obs-document",
        "projector-document",
    );
    document.addEventListener("fullscreenchange", updateFullscreen);
});
onUnmounted(() => {
    clearInterval(heartbeat);
    window.removeEventListener("message", place);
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
            <ReceiverCountdown v-if="closingAt && !closed && !revoked" :deadline="closingAt" :clock-offset="clockOffset" />
            <GraphicStage v-if="state && !closed && !revoked"
                :audio="projectorAudio"
                :output-token="token"
                :snapshot="state?.snapshot"
                :logo-overlay="state?.logo_overlay"
                :ticker="state?.ticker"
                :background="state?.background"
                :prepared="state?.prepared_media"
                :quiet="!projectorAudio.main_sent || tvDisplay || revoked"
                :clock-offset="clockOffset"
                :revision="state?.revision"
                :fade="state?.fade_ms ?? 300"
                :reduced="state?.reduced_motion"
                output
            />
        </div>
        <div v-if="!fullscreen && !tvDisplay" class="projector-controls">
            <p v-if="revoked">This output link has expired.</p>
            <template v-else
                ><span
                    >Move this window to the projector display · Double-click
                    the screen to enter fullscreen · Esc to exit.</span
                ><button @click="enterFullscreen">
                    <Maximize :size="18" />{{
                        destination
                            ? "Present on " + destination.label
                            : "Enter fullscreen"
                    }}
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
