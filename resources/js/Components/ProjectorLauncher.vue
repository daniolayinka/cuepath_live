<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from "vue";
import { Cast } from "lucide-vue-next";
import StudioPopover from "./StudioPopover.vue";

const emit = defineEmits(["dismiss"]);
const props = defineProps({ token: String, user: Object, modal: Boolean });
const key = `cuepath.projector.${props.user.workspace_id}.${props.user.id}`;
const preferred = ref("");
try {
    preferred.value = localStorage.getItem(key) || "";
} catch {}
const outputs = ref(null);
defineExpose({ show: () => props.modal ? outputs.value?.showModal() : outputs.value?.show() });
const fullscreenDialog = ref(null);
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
watch(canEnterFullscreen, available => {
    if (!available) fullscreenDialog.value?.close();
});
function confirmFullscreen() {
    fullscreenHint.value = "";
    fullscreenDialog.value.showModal();
}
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
        fullscreenDialog.value?.close();
    } catch {
        fullscreenHint.value = "The browser requires confirmation in the projector window. Choose Focus projector, then press Enter.";
    }
}
function focusProjectorControl() {
    if (!child || child.closed) return;
    fullscreenDialog.value?.close();
    child.focus();
    child.document.querySelector(".projector-controls button")?.focus({ preventScroll: true });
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
function closeProjector() {
    child?.close();
    if (child && !child.closed) {
        message.value = "The browser kept the projector open. Close its window manually.";
        return;
    }
    child = null;
    request = null;
    fullscreenHint.value = "";
    message.value = "";
    status.value = "Closed";
    try {
        sessionStorage.removeItem(key + ".opened");
    } catch {}
}
function receive(e) {
    if (e.origin !== location.origin || !e.source) return;
    if (!child && e.data?.type === "cuepath-projector-status") {
        try {
            if (
                e.source.closed || e.source.opener !== window ||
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
        <component :is="modal ? 'dialog' : StudioPopover"
            ref="outputs"
            v-bind="modal ? { class: 'fullscreen-dialog', 'aria-label': 'Projector setup' } : {
                label: 'Outputs', buttonClass: 'secondary outputs-trigger', alignEnd: true, heading: true
            }"
            @dismiss="emit('dismiss')"
        >
            <template #heading-actions><slot name="heading-actions" /></template>
            <template #trigger
                ><Cast :size="16" /> Outputs
                <span
                    v-if="message || status === 'Disconnected'"
                    aria-label="Projector needs attention"
                    >●</span
                >
                ▾</template
            >
            <div v-if="modal" class="projector-dialog-heading"><h2>Projector setup</h2><button type="button" @click="outputs.close()">Close</button></div>
            <component :is="modal ? 'div' : 'details'" :class="{ 'studio-output-group': !modal }" :name="modal ? undefined : 'studio-output'">
            <summary v-if="!modal">Projector · {{ status }}</summary>
            <section class="output-section"><h3 v-if="modal"><Cast :size="19" />Projector <small>{{ status }}</small></h3>
            <slot name="projector-intro" />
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
                    @click="confirmFullscreen"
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
                <button v-if="child && !child.closed" class="secondary" @click="closeProjector">
                    Close projector
                </button>
            </div>
            <p v-if="!supported">
                Move the projector window to the intended display manually.
            </p>
            </section>
            </component>
            <details v-if="!modal" class="studio-output-group" name="studio-output"><summary>Programme link</summary>
            <section class="output-section">
            <slot />
            </section></details>
        <slot name="programme" />
        </component>
        <dialog ref="fullscreenDialog" class="fullscreen-dialog" aria-labelledby="projector-dialog-title">
            <h2 id="projector-dialog-title">Enter fullscreen{{ target?.label ? " on " + target.label : "" }}?</h2>
            <p>Press Enter or click Enter fullscreen to present.</p>
            <p v-if="fullscreenHint" role="alert">{{ fullscreenHint }}</p>
            <div class="dialog-actions">
                <button class="primary" autofocus @click="fullscreenHint ? focusProjectorControl() : fullscreenProjector()">
                    {{ fullscreenHint ? "Focus projector" : "Enter fullscreen" }}
                </button>
                <button class="secondary" @click="fullscreenDialog.close()">Stay windowed</button>
            </div>
        </dialog>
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

.output-warning {border-inline-start:3px solid #cb941f;padding:8px;background:var(--ui-soft);}
.output-section p {margin:0;font-size:13px;}
.fullscreen-dialog {
    margin: auto;
    width: min(24rem, 90vw);
    padding: 1.25rem;
    border: 1px solid var(--ui-border, #aab2c7);
    border-radius: 10px;
}
.fullscreen-dialog::backdrop { background: #0009; }
.fullscreen-dialog h2 { margin: 0; font-size: 1.2rem; }
.dialog-actions { display: flex; gap: .5rem; flex-wrap: wrap; }
.fullscreen-dialog[aria-label="Projector setup"] {
    box-sizing:border-box; width:min(28rem, calc(100vw - 32px)); max-height:90dvh;
    overflow:auto; padding:clamp(16px, 3vw, 24px); color-scheme:dark;
}
.projector-dialog-heading {display:flex;align-items:center;justify-content:space-between;gap:12px;padding-bottom:14px;margin-bottom:16px;border-bottom:1px solid var(--ui-border);}
.fullscreen-dialog .output-section {gap:16px;}
.fullscreen-dialog .output-section label {gap:6px;}
.fullscreen-dialog .output-section select {box-sizing:border-box;width:100%;min-height:44px;padding:8px 12px;border:1px solid var(--ui-border);border-radius:6px;background:var(--ui-panel);color:var(--ui-ink);}
.fullscreen-dialog .output-section select:focus-visible {outline:2px solid #b5c83b;outline-offset:2px;}
</style>
