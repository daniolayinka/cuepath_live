<script setup>
import { onBeforeUnmount, ref, useId } from "vue";
import copyGlyph from "../assets/live-inputs/copy.svg?raw";
import qrGlyph from "../assets/live-inputs/qr.svg?raw";
import { api } from "../lib/api";

const props = defineProps({ input: { type: Object, required: true } });
const disclosureId = useId();
const qr = ref("");
const expanded = ref(false);
const manualLink = ref("");
const message = ref("");
const controller = new AbortController();
let pending;

function invite() {
    pending ??= api(
        `/studio/live-inputs/sources/${props.input.id}/invite`,
        "GET",
        undefined,
        { signal: controller.signal },
    )
        .then((data) => data.sender_url)
        .catch((error) => {
            pending = null;
            throw error;
        });
    return pending;
}

async function copy() {
    message.value = "";
    try {
        const url = await invite();
        if (controller.signal.aborted) return;
        try {
            await navigator.clipboard.writeText(url);
            manualLink.value = "";
            message.value = "Invite copied";
        } catch {
            manualLink.value = url;
            message.value = "Select and copy the invite below.";
        }
    } catch {
        message.value = "Could not load the invite. Try again.";
    }
}

async function toggleQr() {
    expanded.value = !expanded.value;
    if (!expanded.value || qr.value) return;
    try {
        const [url, { default: QRCode }] = await Promise.all([
            invite(),
            import("qrcode"),
        ]);
        if (!controller.signal.aborted)
            qr.value = await QRCode.toDataURL(url, { width: 256, margin: 4 });
    } catch {
        expanded.value = false;
        message.value =
            "Could not show the QR code. Try again or copy the invite.";
    }
}
onBeforeUnmount(() => controller.abort());
</script>

<template>
    <div class="phone-invite">
        <div class="invite-actions">
            <button type="button" data-copy-invite @click="copy">
                <span aria-hidden="true" v-html="copyGlyph"></span> Copy invite
            </button>
            <button
                type="button"
                :aria-expanded="expanded"
                :aria-controls="disclosureId"
                :aria-label="`${expanded ? 'Hide' : 'Show'} QR for ${input.name}`"
                @click="toggleQr"
            >
                <span aria-hidden="true" v-html="qrGlyph"></span
                >{{ expanded ? "Hide QR" : "Show QR" }}
            </button>
        </div>
        <div :id="disclosureId" v-show="expanded">
            <img
                v-if="qr"
                :src="qr"
                :alt="`Phone camera invite QR code for ${input.name}`"
            />
        </div>
        <span role="status">{{ message }}</span>
        <label v-if="manualLink"
            >Phone camera invite
            <input
                readonly
                :value="manualLink"
                @focus="$event.target.select()"
            />
        </label>
    </div>
</template>

<style scoped>
.invite-actions button {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
}
.invite-actions span :deep(svg) {
    display: block;
    width: 20px;
    height: 20px;
}
.invite-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.phone-invite img {
    display: block;
    max-width: 100%;
    height: auto;
    margin: 8px auto 0;
}
</style>
