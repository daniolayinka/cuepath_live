// Keep animated formats, SVGs and undecodable images unchanged.
export async function optimiseImage(file, env = window) {
    if (!["image/jpeg", "image/png"].includes(file.type)) return file;
    let bitmap;
    try {
        if (file.type === "image/png") {
            const bytes = new Uint8Array(await file.arrayBuffer());
            const view = new DataView(bytes.buffer);
            for (let at = 8; at + 12 <= bytes.length;) {
                const type = String.fromCharCode(
                    ...bytes.subarray(at + 4, at + 8),
                );
                if (type === "acTL") return file;
                if (type === "IDAT") break;
                at += view.getUint32(at) + 12;
            }
        }
        bitmap = await env.createImageBitmap(file);
        const ratio = Math.min(1, 3840 / bitmap.width, 2160 / bitmap.height);
        const canvas = env.document.createElement("canvas");
        canvas.width = Math.max(1, Math.round(bitmap.width * ratio));
        canvas.height = Math.max(1, Math.round(bitmap.height * ratio));
        const context = canvas.getContext("2d");
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise((resolve) =>
            canvas.toBlob(resolve, "image/webp", 0.92),
        );
        if (
            !blob ||
            blob.type !== "image/webp" ||
            blob.size >= file.size * 0.95
        )
            return file;
        return new File([blob], file.name.replace(/\.[^.]+$/, "") + ".webp", {
            type: blob.type,
            lastModified: file.lastModified,
        });
    } catch {
        return file;
    } finally {
        bitmap?.close();
    }
}
