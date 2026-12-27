<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from "vue";
import { Cast, Radio } from "lucide-vue-next";
import StudioPopover from "./StudioPopover.vue";

const emit = defineEmits(["dismiss"]);
const props = defineProps({ token: String, user: Object });
const key = `cuepath.projector.${props.user.workspace_id}.${props.user.id}`;
const preferred = ref("");
try {
    preferred.value = localStorage.getItem(key) || "";
} catch {}
const fullscreenHint = ref("");
const displays = ref([]),
    status = ref("Closed"),
    message = ref("");
let details,
    child,
    heartbeat = 0,
    timer;
const signature = (s) =>
    JSON.stringify([s.label, s.width, s.height, s.isInternal]);
const target = computed(() =>
    displays.value.find((s) => signature(s) === preferred.value),
);
function refresh() {
    displays.value = [...details.screens];
    if (
        target.value &&
        message.value.startsWith("Selected display disconnected")
    )
        message.value = "";
    if (preferred.value && !target.value)
        message.value =
            "Selected display disconnected. Choose another display.";
}
async function detect() {
    try {
        details?.removeEventListener("screenschange", refresh);
        details = await window.getScreenDetails();
        details.addEventListener("screenschange", refresh);
        refresh();
        if (!preferred.value || target.value) message.value = "";
    } catch {
        displays.value = [];
        message.value =
            "Display selection unavailable. Move the projector window to the intended display manually.";
    }
}
function choose(value) {
    fullscreenHint.value = "";
    preferred.value = value;
    try {
        localStorage.setItem(key, value);
    } catch {}
    message.value = "";
}

let request;
watch(() => props.token, () => {
    const wasOpen = child && !child.closed;
    child = null;
    request = null;
    status.value = "Closed";
    message.value = wasOpen ? "Output link replaced. Reopen the projector to reconnect." : "";
});
function sendDestination() {
    if (child && !child.closed && request)
        child.postMessage(request, location.origin);
}
const canEnterFullscreen = computed(
    () =>
        (status.value === "Windowed" && !preferred.value) ||
        (status.value ===
            "Windowed on " + (target.value?.label || "selected display") &&
            preferred.value === request?.destination?.signature),
);
async function fullscreenProjector() {
    fullscreenHint.value = "";
    if (!child || child.closed || !canEnterFullscreen.value) return;
    try {
        const surface = child.document.querySelector(".projector-screen");
        if (!surface) throw Error();
        await surface.requestFullscreen({
            ...(target.value ? { screen: target.value } : {}),
            navigationUI: "hide",
        });
    } catch {
        try {
            const button = child?.document.querySelector(
                ".projector-controls button",
            );
            if (!button || child.closed) throw Error();
            child.focus();
            button.focus({ preventScroll: true });
            fullscreenHint.value =
                "Press Enter on your keyboard to put the focused projector window in fullscreen.";
        } catch {
            fullscreenHint.value =
                "Bring the projector window to the front and press its fullscreen button.";
        }
    }
}
function launch() {
    fullscreenHint.value = "";
    const display = target.value;
    if (
        preferred.value &&
        (!display ||
            displays.value.filter((s) => signature(s) === preferred.value)
                .length !== 1)
    ) {
        message.value =
            "Detect displays and select the intended display, or choose manual placement.";
        return;
    }
    request = {
        type: "cuepath-projector-place",
        id: crypto.randomUUID(),
        destination: display
            ? {
                  signature: signature(display),
                  label: display.label || "selected display",
                  left: display.availLeft,
                  top: display.availTop,
                  width: display.availWidth,
                  height: display.availHeight,
              }
            : null,
    };
    if (!child || child.closed) {
        const bounds = display
            ? `,left=${display.availLeft},top=${display.availTop},width=${display.availWidth},height=${display.availHeight}`
            : ",width=960,height=540";
        child = window.open(
            "/projector/" + encodeURIComponent(props.token),
            "cuepath-projector-window-" + props.user.id,
            "popup=yes,resizable=yes" + bounds,
        );
        if (!child) {
            message.value = "Allow pop-ups for CuePath and try again.";
            return;
        }
    }
    heartbeat = Date.now();
    try {
        sessionStorage.setItem(key + ".opened", "1");
    } catch {}
    status.value = "Opening";
    message.value = "";
    child.focus();
    sendDestination();
}
function receive(e) {
    if (e.origin !== location.origin || !e.source) return;
    if (!child && e.data?.type === "cuepath-projector-status") {
        try {
            if (
                e.source.opener !== window ||
                e.source.location.pathname !== "/projector/" + props.token
            )
                return;
            child = e.source;
            request = {
                id: e.data.id,
                destination: e.data.destination ?? null,
            };
        } catch {
            return;
        }
    }
    if (e.source !== child || !child) return;
    if (e.data?.type === "cuepath-projector-ready") {
        sendDestination();
        return;
    }
    if (e.data?.type !== "cuepath-projector-status") return;
    heartbeat = Date.now();
    if (e.data.id !== request?.id) {
        sendDestination();
        return;
    }
    if (e.data.fullscreen) fullscreenHint.value = "";
    status.value = e.data.fullscreen ? "Fullscreen" : "Windowed";
    if (request.destination) {
        status.value += e.data.onTarget
            ? " on " + request.destination.label
            : " on another display";
        message.value = e.data.onTarget
            ? ""
            : "In the projector, choose Present on " +
              request.destination.label +
              ". If it opened as a tab, detach it into its own window or open Studio in a standalone browser.";
    }
}
onMounted(async () => {
    try {
        if (sessionStorage.getItem(key + ".opened"))
            status.value = "Disconnected";
    } catch {}
    window.addEventListener("message", receive);
    timer = setInterval(() => {
        if (child?.closed) {
            child = null;
            status.value = "Disconnected";
            fullscreenHint.value = "";
            message.value = "";
        } else if (child && Date.now() - heartbeat > 12000) {
            status.value = "Status unavailable";
            message.value =
                "The projector window has not responded. If your browser opened a tab, open Studio in a standalone browser and allow pop-ups.";
        }
    }, 2000);
    try {
        if (
            preferred.value &&
            (await navigator.permissions.query({ name: "window-management" }))
                .state === "granted"
        )
            await detect();
    } catch {}
});
onBeforeUnmount(() => {
    clearInterval(timer);
    window.removeEventListener("message", receive);
    details?.removeEventListener("screenschange", refresh);
});
const supported =
    typeof window !== "undefined" &&
    typeof window.getScreenDetails === "function";
</script>
<template>
    <div class="projector-actions">
        <StudioPopover
            label="Outputs"
            button-class="secondary outputs-trigger"
            align-end
            @dismiss="emit('dismiss')"
            hover heading
        >
            <template #trigger
                ><Cast :size="16" /> Outputs
                <span
                    v-if="message || status === 'Disconnected'"
                    aria-label="Projector needs attention"
                    >●</span
                >
                ▾</template
            >
            <section class="output-section"><h3><Cast :size="19" />Projector <small>{{ status }}</small></h3>
            <p v-if="message" class="output-warning" role="status">{{ message }}</p>
            <label
                >Display<select
                    aria-label="Projector display"
                    :value="preferred"
                    @change="choose($event.target.value)"
                >
                    <option value="">Manual placement</option>
                    <option v-if="preferred && !target" :value="preferred">
                        Remembered display unavailable
                    </option>
                    <option
                        v-for="(screen, index) in displays"
                        :key="index"
                        :value="signature(screen)"
                    >
                        {{ screen.label || "Display " + (index + 1) }}
                    </option>
                </select></label
            >
            <div class="projector-buttons">
                <button
                    v-if="canEnterFullscreen"
                    class="primary"
                    @click="fullscreenProjector"
                >
                    Enter fullscreen{{
                        target ? " on " + (target.label || "selected display") : ""
                    }}
                </button>
                <button v-if="!canEnterFullscreen && (!preferred || target)" class="primary" @click="launch">
                    {{
                        status === "Disconnected"
                            ? "Restore projector"
                            : child && !child.closed
                              ? "Focus projector"
                              : "Open projector"
                    }}{{ target ? " on " + target.label : "" }}
                </button>
                <button v-if="supported" class="secondary" @click="detect">
                    Detect displays
                </button>
                <button v-if="preferred && !target" class="secondary" @click="choose(''); launch()">Place manually</button>
            </div>
            <p v-if="fullscreenHint" role="status">{{ fullscreenHint }}</p>
            <p v-if="!supported">
                Move the projector window to the intended display manually.
            </p>
            </section>
            <section class="output-section broadcast"><h3><Radio :size="19" />Broadcast software</h3>
            <slot />
            </section>
        <slot name="programme" />
        </StudioPopover>
    </div>
</template>
<style scoped>
.projector-actions {
    display: inline-flex;
    align-items: center;
    gap: 1px;
}
.projector-actions :deep(.studio-popover:popover-open) {
    display: grid;
    gap: 10px;
}
.output-section {display:grid;gap:9px;}
.projector-buttons {display:flex;flex-wrap:wrap;gap:8px;}
.projector-buttons button {flex:1 1 auto;min-width:0;white-space:normal;}
.output-section h3 {display:flex;gap:8px;align-items:center;margin:0;font-size:15px;}
.output-section small {font-weight:500;border:1px solid var(--ui-border);padding:3px 6px;border-radius:4px;}
.output-section label {display:grid;gap:4px;}
.broadcast {border-top:1px solid var(--ui-border);padding-top:14px;}
.output-warning {border-inline-start:3px solid #cb941f;padding:8px;background:var(--ui-soft);}
.output-section p {margin:0;font-size:13px;}
</style>
