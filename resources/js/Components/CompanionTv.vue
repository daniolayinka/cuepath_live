<script setup>
import { ref, onMounted, onBeforeUnmount } from "vue";
import { api } from "../lib/api";

const props = defineProps({ inline: Boolean, url: String, projector: String, receiverId: String, pairUrl: { type: String, default: "/studio/companion/display" } });
const expanded = ref(false), code = ref(""), message = ref(""), busy = ref(false);
const castReady = ref(false), connected = ref(false);
let context, disposed = false, loading = false;
function updateCast() {
    const state = context.getCastState();
    castReady.value = state !== cast.framework.CastState.NO_DEVICES_AVAILABLE;
    connected.value = !!context.getCurrentSession();
}
function initialiseCast() {
    if (disposed || context || !window.cast?.framework) return;
    context = cast.framework.CastContext.getInstance();
    context.setOptions({ receiverApplicationId: props.receiverId, autoJoinPolicy: chrome.cast.AutoJoinPolicy.ORIGIN_SCOPED });
    context.addEventListener(cast.framework.CastContextEventType.CAST_STATE_CHANGED, updateCast);
    updateCast();
}
function toggle() {
    expanded.value = !expanded.value;
    if (!expanded.value || !props.receiverId || !window.isSecureContext) return;
    if (window.cast?.framework) return initialiseCast();
    if (loading) return;
    loading = true;
    window.__onGCastApiAvailable = available => { if (available) initialiseCast(); };
    if (!document.querySelector("#cuepath-cast-sdk")) {
        const script = document.createElement("script");
        script.id = "cuepath-cast-sdk";
        script.src = "https://www.gstatic.com/cv/js/sender/v1/cast_sender.js?loadCastFramework=1";
        script.onerror = () => { loading = false; script.remove(); };
        document.head.append(script);
    }
}
async function pair() {
    busy.value = true;
    try {
        await api(props.pairUrl, "POST", { code: code.value.trim().toUpperCase() });
        code.value = "";
        message.value = "TV paired. Opening the live programme.";
    } catch (error) { message.value = error.message; }
    finally { busy.value = false; }
}
async function startCast() {
    busy.value = true;
    try {
        await context.requestSession();
        await context.getCurrentSession().sendMessage("urn:x-cast:com.cuepath.projector", { path: new URL(props.projector, location.href).pathname });
        message.value = "Programme sent to TV.";
    } catch { message.value = "Casting did not start. Try again or use a TV code."; }
    finally { busy.value = false; }
}
onMounted(() => { if (props.inline) toggle(); });
onBeforeUnmount(() => {
    disposed = true;
    context?.removeEventListener(cast.framework.CastContextEventType.CAST_STATE_CHANGED, updateCast);
});
</script>
<template>
    <section class="tv-controls">
        <button v-if="!inline" :aria-expanded="expanded" @click="toggle">Present on TV</button>
        <div v-if="expanded">
            <p>Open <strong>{{ url }}</strong> in the TV browser and enter its code here.</p>
            <form @submit.prevent="pair"><label>TV code <input type="text" placeholder="8-character code" spellcheck="false" v-model="code" maxlength="8" autocapitalize="characters" autocomplete="off" required></label>
                <button :disabled="busy || code.trim().length !== 8">Pair TV</button></form>
            <button v-if="castReady" :disabled="busy" @click="startCast">Choose a Cast device</button>
            <button v-if="connected" @click="context.endCurrentSession(true); message = ''">Stop casting</button>
            <p role="status">{{ message }}</p>
        </div>
    </section>
</template>
<style scoped>
.tv-controls {margin-block:12px}
.tv-controls form {display:flex;flex-wrap:wrap;align-items:end;gap:8px;margin-bottom:8px}
.tv-controls label {display:grid;gap:4px}
.tv-controls input[type=text] {box-sizing:border-box;width:14em;max-width:100%;min-height:40px;padding:6px 10px;border:1px solid var(--ui-border,#5673a4);border-radius:5px;background:var(--ui-panel,#0a1732);color:var(--ui-ink,#e5e9ff)}
.tv-controls input:focus-visible {outline:2px solid var(--ui-focus,currentColor);outline-offset:2px}
</style>
