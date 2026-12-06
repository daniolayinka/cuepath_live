import workerUrl from "pdfjs-dist/build/pdf.worker.min.mjs?url";
let library;
const documents = new Map();
function renderingOptions() {
    const base = import.meta.env.DEV
        ? new URL("/node_modules/pdfjs-dist/", import.meta.url).href
        : `${import.meta.env.BASE_URL}pdf-assets/`;
    return {
        isEvalSupported: false,
        enableXfa: false,
        useSystemFonts: false,
        cMapUrl: base + "cmaps/",
        cMapPacked: true,
        standardFontDataUrl: base + "standard_fonts/",
        wasmUrl: base + "wasm/",
    };
}
export async function pdfLibrary() {
    library ||= import("pdfjs-dist").then((pdf) => {
        pdf.GlobalWorkerOptions.workerSrc = workerUrl;
        return pdf;
    });
    return library;
}
export function acquirePdf(url) {
    let entry = documents.get(url);
    if (!entry) {
        entry = { refs: 0, task: null, promise: null };
        entry.promise = pdfLibrary().then((pdf) => {
            entry.task = pdf.getDocument({
                url,
                ...renderingOptions(),
            });
            return entry.task.promise;
        });
        documents.set(url, entry);
    }
    entry.refs++;
    let released = false;
    return {
        promise: entry.promise,
        release() {
            if (released) return;
            released = true;
            if (--entry.refs === 0) {
                documents.delete(url);
                entry.promise.then(() => entry.task?.destroy()).catch(() => {});
            }
        },
    };
}
export async function inspectPdf(file) {
    const pdf = await pdfLibrary();
    const task = pdf.getDocument({
        data: new Uint8Array(await file.arrayBuffer()),
        ...renderingOptions(),
    });
    try {
        return (await task.promise).numPages;
    } finally {
        await task.destroy();
    }
}
