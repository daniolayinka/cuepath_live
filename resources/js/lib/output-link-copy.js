import { nextTick, ref } from "vue";

export function useOutputLinkCopy() {
    const manualCopy = ref(false);
    const manualLink = ref(null);

    async function selectManualLink() {
        manualCopy.value = true;
        await nextTick();
        manualLink.value?.focus();
        manualLink.value?.select();
    }
    async function copyOutputLink(url) {
        try {
            if (navigator.clipboard?.writeText) {
                await navigator.clipboard.writeText(url);
            } else {
                await selectManualLink();
                if (!document.execCommand("copy")) throw new Error();
            }
            manualCopy.value = false;
            return true;
        } catch {
            await selectManualLink();
            return false;
        }
    }

    return { manualCopy, manualLink, copyOutputLink };
}
