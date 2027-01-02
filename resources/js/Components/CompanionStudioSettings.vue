<script setup>
import { ref } from "vue";
import { api } from "../lib/api";

const props = defineProps({ live: Object });
const emit = defineEmits(["saved"]);
const dialog = ref(null);
const library = ref(null);
const section = ref("logo");
const brand = ref({});
const overlay = ref({});
const transition = ref({});
const busy = ref(false);
const error = ref("");

async function show() {
    dialog.value.showModal();
    busy.value = true;
    error.value = "";
    library.value = null;
    try {
        library.value = await api("/studio/library");
        brand.value = { ...library.value.branding };
        overlay.value = { enabled: false, corner: "top-right", avoid_ticker: true,
            logo_id: brand.value.logo_id ?? null, ...props.live?.logo_overlay };
        transition.value = { fade_ms: props.live?.fade_ms ?? 300, reduced_motion: !!props.live?.reduced_motion };
        section.value = library.value.canSelectLogo ? "logo" : "brand";
    } catch (cause) { error.value = cause.message; }
    finally { busy.value = false; }
}
defineExpose({ show });

async function save() {
    busy.value = true;
    error.value = "";
    try {
        if (section.value === "logo") {
            const { enabled, logo_id, corner, avoid_ticker } = overlay.value;
            await api("/studio/branding/overlay", "PUT", { enabled, logo_id, corner, avoid_ticker });
        } else {
            const { name, background, foreground, accent } = brand.value;
            const values = section.value === "brand" ? { name, background, foreground, accent } : transition.value;
            await api("/studio/branding", "PUT", { section: section.value, ...values });
        }
        emit("saved");
        dialog.value.close();
    } catch (cause) { error.value = cause.message; }
    finally { busy.value = false; }
}
async function persistPresentationLogo(id) {
    const result = await api("/studio/branding", "PATCH", { logo_id: id });
    brand.value.logo_id = result.branding.logo_id;
    emit("saved");
}
async function selectPresentationLogo(event) {
    const select = event.target;
    busy.value = true;
    error.value = "";
    try { await persistPresentationLogo(Number(select.value) || null); }
    catch (cause) {
        select.value = brand.value.logo_id ?? "";
        error.value = cause.message;
    } finally { busy.value = false; }
}
async function upload(event) {
    const file = event.target.files[0];
    if (!file) return;
    busy.value = true;
    error.value = "";
    try {
        const body = new FormData();
        body.append("logo", file);
        const logo = await api("/studio/logos", "POST", body);
        library.value.logos.unshift(logo);
        await persistPresentationLogo(logo.id);
    } catch (cause) { error.value = cause.message; }
    finally { busy.value = false; event.target.value = ""; }
}
</script>
<template>
    <dialog ref="dialog" aria-labelledby="companion-settings-title" @cancel="busy && $event.preventDefault()">
        <header><h2 id="companion-settings-title">Studio settings</h2><button :disabled="busy" @click="dialog.close()">Close</button></header>
        <p v-if="error" role="alert">{{ error }}</p>
        <p v-if="!library && busy" role="status">Loading settings…</p>
        <form v-if="library?.branding" @submit.prevent="save">
            <fieldset :disabled="busy">
                <div class="sections">
                    <button v-for="[id, label] in [['logo','Logo overlay'],['brand','Brand colours'],['transitions','Transitions']].filter(([id]) => id !== 'logo' || library.canSelectLogo)"
                        :key="id" type="button" :aria-pressed="section === id" @click="section = id">{{ label }}</button>
                </div>
                <template v-if="section === 'logo'">
                    <label>Presentation logo<select :value="brand.logo_id ?? ''" @change="selectPresentationLogo"><option value="">No logo</option><option v-for="logo in library.logos" :key="logo.id" :value="logo.id">{{ logo.name }}</option></select></label>
                    <label>Upload a logo<input type="file" accept="image/png,image/jpeg,image/webp" @change="upload"></label>
                    <label><input type="checkbox" v-model="overlay.enabled"> Show logo</label>
                    <label>Overlay logo<select v-model="overlay.logo_id" :required="overlay.enabled"><option :value="null">Choose a logo</option><option v-for="logo in library.logos" :key="logo.id" :value="logo.id">{{ logo.name }}</option></select></label>
                    <fieldset class="corner-picker">
                        <legend>Position</legend>
                        <div>
                            <button v-for="corner in ['top-left','top-right','bottom-left','bottom-right']"
                                :key="corner" type="button" class="secondary"
                                :aria-label="corner.replace('-', ' ')" :title="corner.replace('-', ' ')"
                                :aria-pressed="overlay.corner === corner" @click="overlay.corner = corner">
                                <svg viewBox="0 0 24 18" width="24" height="18" aria-hidden="true">
                                    <rect x="1" y="1" width="22" height="16" rx="2" fill="none" stroke="currentColor" stroke-width="1.5" />
                                    <rect :x="corner.endsWith('left') ? 4 : 13" :y="corner.startsWith('top') ? 4 : 9"
                                        width="7" height="5" rx="1" fill="currentColor" />
                                </svg>
                            </button>
                        </div>
                    </fieldset>
                    <label><input type="checkbox" v-model="overlay.avoid_ticker"> Keep clear of ticker</label>
                </template>
                <template v-else-if="section === 'brand'">
                    <label>Organisation name<input v-model="brand.name" required maxlength="100"></label>
                    <label v-for="[key,label] in [['background','Background'],['foreground','Text'],['accent','Accent']]" :key="key">{{ label }} <input type="color" v-model="brand[key]"></label>
                </template>
                <template v-else>
                    <label>Fade duration · {{ transition.fade_ms }} ms<input type="range" min="100" max="1500" step="50" v-model.number="transition.fade_ms"></label>
                    <label><input type="checkbox" v-model="transition.reduced_motion"> Reduce motion</label>
                </template>
                <button type="submit" class="primary">{{ section === "logo" ? "Apply logo to Live" : "Save settings" }}</button>
            </fieldset>
        </form>
        <p v-else-if="library">Studio settings are unavailable for this workspace.</p>
    </dialog>
</template>
<style scoped>
dialog {margin:auto;padding:18px;width:min(28rem,94vw);max-height:90dvh;overflow:auto;background:#102247;color:#e5e9ff;border:1px solid #53688e;border-radius:10px;}
dialog::backdrop {background:#0009;}
header,.sections {display:flex;align-items:center;gap:8px;flex-wrap:wrap;}
header {justify-content:space-between;margin-bottom:12px;}
header h2 {margin:0;}
fieldset {display:grid;gap:12px;border:0;padding:0;min-width:0;}
.corner-picker > div {display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:6px;}
.corner-picker button {display:grid;place-items:center;min-height:44px;}
label {display:block;}
select,input:not([type=checkbox],[type=color]) {display:block;width:100%;margin-top:4px;padding:6px;}
select,input {color-scheme:dark;background:#0a1732;color:white;}
button[aria-pressed=true] {box-shadow:inset 0 -3px #adc113;}
</style>
