import { defineConfig } from "@playwright/test";
export default defineConfig({
    testDir: "./tests/Browser",
    timeout: 90000,
    workers: 1,
    use: {
        baseURL: process.env.PLAYWRIGHT_BASE_URL || "http://127.0.0.1:8097",
        headless: true,
        channel: "chrome",
        viewport: { width: 1512, height: 1000 },
        trace: "retain-on-failure",
    },
    reporter: "list",
});
