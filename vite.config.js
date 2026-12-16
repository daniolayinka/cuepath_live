import { defineConfig, loadEnv } from "vite";
import { cpSync, mkdirSync, readFileSync, readdirSync } from "node:fs";
import { resolve } from "node:path";
import laravel from "laravel-vite-plugin";
import vue from "@vitejs/plugin-vue";
import tailwindcss from "@tailwindcss/vite";
export default defineConfig(({ mode }) => {
    const appUrl = loadEnv(mode, process.cwd(), "APP_URL").APP_URL;
    return {
        plugins: [
            laravel({
                input: ["resources/js/app.js"],
                refresh: true,
                detectTls: appUrl?.startsWith("https://")
                    ? new URL(appUrl).hostname
                    : false,
            }),
            vue(),
            tailwindcss(),
            {
                name: "pdf-rendering-assets",
                configureServer() {
                    // The app serves PDF dependencies from its own origin even
                    // while the rest of the UI uses the Vite development server.
                    const target = resolve("public/build/pdf-assets");
                    mkdirSync(target, { recursive: true });
                    cpSync(
                        resolve(
                            "node_modules/pdfjs-dist/build/pdf.worker.min.mjs",
                        ),
                        resolve(target, "pdf.worker.min.mjs"),
                    );
                    for (const directory of ["cmaps", "standard_fonts", "wasm"])
                        cpSync(
                            resolve("node_modules/pdfjs-dist", directory),
                            resolve(target, directory),
                            { recursive: true },
                        );
                },
                generateBundle() {
                    this.emitFile({
                        type: "asset",
                        fileName: "pdf-assets/pdf.worker.min.mjs",
                        source: readFileSync(
                            resolve(
                                "node_modules/pdfjs-dist/build/pdf.worker.min.mjs",
                            ),
                        ),
                    });
                    for (const directory of [
                        "cmaps",
                        "standard_fonts",
                        "wasm",
                    ]) {
                        const base = resolve(
                            "node_modules/pdfjs-dist",
                            directory,
                        );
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
    };
});
