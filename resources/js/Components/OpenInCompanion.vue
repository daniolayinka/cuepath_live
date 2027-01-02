<script setup>
import { computed, inject } from "vue";
import { Smartphone } from "lucide-vue-next";

const props = defineProps({ library: String, context: Object, resourceStatus: String });
const available = inject("companionAvailable", false);
const connection = inject("studioConnectionState");
const speed = inject("internetSpeed");
function rate(value) {
    if (connection?.value === "offline") return "0";
    if (value == null) return "—";
    return value < 0.1 ? "<0.1" : String(Number(value.toFixed(1)));
}
const labels = {
    checking: "Checking connection",
    connected: "CuePath connected",
    slow: "Slow CuePath response",
    offline: "Device offline",
    unconfirmed: "Connection unconfirmed",
    "server-error": "Server returned an error",
    access: "Access required",
    expired: "Output link expired",
};
const status = computed(() => connection?.value === "connected" && props.resourceStatus
    ? props.resourceStatus : labels[connection?.value]);
const href = computed(() => {
    const params = new URLSearchParams({ library: props.library || "" });
    for (const [key, value] of Object.entries(props.context || {})) {
        if (value != null && value !== "") params.set(key, String(value));
    }
    return "/companion?" + params;
});
</script>
<template>
    <div v-if="available || status" class="companion-shortcut-row">
        <button v-if="speed" type="button" class="connection-status" :class="{ offline: connection === 'offline' }"
            :aria-label="`Download ${rate(speed.download.value)} Mbps, upload ${rate(speed.upload.value)} Mbps. ${connection === 'offline' ? 'Offline' : 'Recheck internet speed'}`"
            :disabled="speed.testing.value || connection === 'offline'" @click="speed.refresh"
            :title="(resourceStatus || status) + ' · Estimated download and upload to Cloudflare. A dash means no measurement. Click to recheck.'">
            <span v-if="connection === 'offline'">Offline</span>
            <span v-for="direction in ['download', 'upload']" :key="direction" class="speed-reading"
                :title="direction === 'download' ? 'Download speed' : 'Upload speed'">
                <svg width="20" height="16" viewBox="0 0 20 16" aria-hidden="true" fill="currentColor">
                    <rect x="1" y="10" width="3" height="4" rx="0.6" />
                    <rect x="5" y="7" width="3" height="7" rx="0.6" />
                    <rect x="9" y="3" width="3" height="11" rx="0.6" />
                    <path :d="direction === 'download' ? 'M16 3v10m-3-3 3 3 3-3' : 'M16 13V3m-3 3 3-3 3 3'"
                        fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                {{ rate(speed[direction].value) }}
            </span> Mbps
        </button>
        <a v-if="available" :href="href" target="_blank" rel="noopener" class="companion-return" title="Open Library in a new tab">
            <Smartphone :size="14" aria-hidden="true" /> Open in Remote
        </a>
    </div>
</template>
<style scoped>
.companion-shortcut-row {
    display: flex;
    justify-content: flex-end;
    align-items:center;
    flex-wrap:wrap;
    gap:4px;
    flex: none;
    padding: 5px 8px;
    border-bottom:1px solid var(--ui-border);
}
.connection-status {
    margin-inline-end: auto;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 0;
    background: transparent;
    border: 0;
    font-variant-numeric: tabular-nums;
    font-size: 12px;
    color: var(--ui-muted);
}
.speed-reading { display: inline-flex; align-items: center; gap: 3px; white-space: nowrap; }
.connection-status.offline:disabled { color: var(--ui-danger); opacity: 1; }
.companion-return {
    margin-inline-start: auto;
    flex: none;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    min-height: 28px;
    padding-inline: 8px;
    background: var(--ui-selected);
    border-radius: 5px;
    color: var(--ui-ink);
    font-size: 12px;
    text-decoration: none;
}
.companion-return:hover, .companion-return:focus-visible { text-decoration: underline; }
</style>
