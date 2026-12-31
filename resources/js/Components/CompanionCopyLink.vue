<script setup>
import { onBeforeUnmount, ref, watch } from "vue";
import { useOutputLinkCopy } from "../lib/output-link-copy";

const props = defineProps({ url: String, label: String });
const { manualCopy, manualLink, copyOutputLink } = useOutputLinkCopy();
const copied = ref(false);
let resetTimer;
onBeforeUnmount(() => clearTimeout(resetTimer));
watch(() => props.url, () => {
    manualCopy.value = false;
    copied.value = false;
});
async function copy() {
    clearTimeout(resetTimer);
    copied.value = await copyOutputLink(props.url);
    if (copied.value) resetTimer = setTimeout(() => { copied.value = false; }, 2500);
}
</script>
<template>
    <div>
        <button type="button" class="secondary copy-link" :aria-label="label" @click="copy"><span :class="{ invisible: copied }">{{ label }}</span><span v-if="copied" class="confirmation">Copied</span></button>
        <span class="sr-only" role="status">{{ copied ? "Link copied." : "" }}</span>
        <label v-if="manualCopy">Copy the link manually
            <input ref="manualLink" readonly :value="url" @focus="$event.target.select()">
        </label>
    </div>
</template>

<style scoped>
.copy-link {position:relative;}
.invisible {visibility:hidden;}
.confirmation {position:absolute;inset:0;display:grid;place-items:center;}
.sr-only {position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);}
</style>
