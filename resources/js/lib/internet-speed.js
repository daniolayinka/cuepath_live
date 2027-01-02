import { onMounted, onUnmounted, ref } from "vue";

const sampleBytes = 256 * 1024;
const intervalMs = 120_000;

async function measure(upload, signal) {
    const options = { signal, credentials: "omit", cache: "no-store", referrerPolicy: "no-referrer" };
    let path = "__down?bytes=" + sampleBytes;
    if (upload) {
        path = "__up";
        const bytes = new Uint8Array(sampleBytes);
        for (let offset = 0; offset < bytes.length; offset += 65536) {
            crypto.getRandomValues(bytes.subarray(offset, offset + 65536));
        }
        options.method = "POST";
        options.body = bytes;
    }
    const start = performance.now();
    const response = await fetch("https://speed.cloudflare.com/" + path, options);
    if (!response.ok) throw new Error("Speed check unavailable");
    const body = await response.arrayBuffer();
    if (!upload && body.byteLength !== sampleBytes) throw new Error("Incomplete download");
    return sampleBytes * 8 / (Math.max(1, performance.now() - start) * 1000);
}

export function useInternetSpeed() {
    const download = ref(null), upload = ref(null), testing = ref(false);
    let active, timer, lastStart = 0;
    async function refresh() {
        if (active || document.hidden || !navigator.onLine) return;
        const controller = new AbortController();
        active = controller;
        testing.value = true;
        lastStart = Date.now();
        try {
            for (const direction of [download, upload]) {
                const signal = AbortSignal.any([controller.signal, AbortSignal.timeout(20000)]);
                try {
                    const speed = await measure(direction === upload, signal);
                    if (!controller.signal.aborted) direction.value = speed;
                } catch {
                    if (!controller.signal.aborted) direction.value = null;
                }
                if (controller.signal.aborted) break;
            }
        } finally {
            if (active === controller) {
                active = null;
                testing.value = false;
            }
        }
    }
    function reset() {
        active?.abort();
        active = null;
        testing.value = false;
        download.value = upload.value = null;
        lastStart = 0;
    }
    function whenVisible() {
        if (!document.hidden && Date.now() - lastStart >= intervalMs) refresh();
    }
    onMounted(() => {
        refresh();
        timer = setInterval(whenVisible, 10000);
        window.addEventListener("offline", reset);
        window.addEventListener("online", refresh);
        document.addEventListener("visibilitychange", whenVisible);
    });
    onUnmounted(() => {
        clearInterval(timer);
        reset();
        window.removeEventListener("offline", reset);
        window.removeEventListener("online", refresh);
        document.removeEventListener("visibilitychange", whenVisible);
    });
    return { download, upload, testing, refresh };
}
