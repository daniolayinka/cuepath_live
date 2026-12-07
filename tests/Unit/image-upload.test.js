import test from "node:test";
import assert from "node:assert/strict";
import { optimiseImage } from "../../resources/js/lib/image-upload.js";
function harness(size = 100) {
    const dimensions = {};
    const bitmap = {
        width: 8000,
        height: 4000,
        close() {
            this.closed = true;
        },
    };
    const canvas = {
        getContext: () => ({ drawImage() {} }),
        toBlob: (resolve) =>
            resolve(new Blob([new Uint8Array(size)], { type: "image/webp" })),
    };
    return {
        bitmap,
        canvas,
        env: {
            createImageBitmap: async () => bitmap,
            document: { createElement: () => canvas },
        },
    };
}
test("large images are resized proportionally and a smaller WebP is used", async () => {
    const h = harness();
    const file = new File([new Uint8Array(1000)], "image.jpg", {
        type: "image/jpeg",
    });
    const optimised = await optimiseImage(file, h.env);
    assert.equal(optimised.type, "image/webp");
    assert.equal(optimised.name, "image.webp");
    assert.equal(h.canvas.width, 3840);
    assert.equal(h.canvas.height, 1920);
    assert.equal(h.bitmap.closed, true);
});
test("larger conversions and decode failures keep the original upload", async () => {
    const file = new File([new Uint8Array(1000)], "image.jpg", {
        type: "image/jpeg",
    });
    assert.equal(await optimiseImage(file, harness(1200).env), file);
    assert.equal(
        await optimiseImage(file, {
            createImageBitmap: async () => {
                throw Error();
            },
        }),
        file,
    );
});
test("animated PNG, WebP and non-images are preserved", async () => {
    const bytes = new Uint8Array(20);
    bytes.set([97, 99, 84, 76], 12);
    const png = new File([bytes], "animated.png", { type: "image/png" });
    assert.equal(await optimiseImage(png, {}), png);
    for (const type of [
        "image/webp",
        "image/gif",
        "video/mp4",
        "application/pdf",
    ]) {
        const file = new File(["original"], "asset", { type });
        assert.equal(await optimiseImage(file, {}), file);
    }
});
