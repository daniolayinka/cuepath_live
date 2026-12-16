function previewError(error) {
    if (/worker|dynamically imported module/i.test(error?.message || ""))
        return new Error(
            "PDF preview could not start. Reload this page and retry the upload.",
        );
    return error;
}
let library;
const documents = new Map();
function renderingOptions() {
    const base = new URL("/build/pdf-assets/", window.location.origin).href;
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
    library ||= import("pdfjs-dist")
        .then((pdf) => {
            // Load from the application origin in development as well as production.
            // A dev-server worker URL can become stale or fail cross-origin startup.
            const worker = new URL(
                "/build/pdf-assets/pdf.worker.min.mjs",
                window.location.origin,
            );
            worker.searchParams.set("v", pdf.version);
            pdf.GlobalWorkerOptions.workerSrc = worker.href;
            return pdf;
        })
        .catch((error) => {
            library = null;
            throw previewError(error);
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
            return entry.task.promise.catch((error) => {
                throw previewError(error);
            });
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
    } catch (error) {
        throw previewError(error);
    } finally {
        await task.destroy();
    }
}
