import { defineConfig } from "vite";
import { readFileSync, readdirSync } from "node:fs";
import { resolve } from "node:path";
import laravel from "laravel-vite-plugin";
import vue from "@vitejs/plugin-vue";
import tailwindcss from "@tailwindcss/vite";
export default defineConfig({
    plugins: [
        laravel({ input: ["resources/js/app.js"], refresh: true }),
        vue(),
        tailwindcss(),
        {
            name: "pdf-rendering-assets",
            apply: "build",
            generateBundle() {
                for (const directory of ["cmaps", "standard_fonts", "wasm"]) {
                    const base = resolve("node_modules/pdfjs-dist", directory);
                    for (const file of readdirSync(base)) {
                        if (!file.endsWith(".md"))
                            this.emitFile({
                                type: "asset",
                                fileName: `pdf-assets/${directory}/${file}`,
                                source: readFileSync(resolve(base, file)),
                            });
                    }
                }
            },
        },
    ],
});
