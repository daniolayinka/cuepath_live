import { defineConfig } from "@playwright/test";
export default defineConfig({
    testDir: "./tests/Browser",
    testMatch: "transcribe.spec.js",
    workers: 1,
    timeout: 30000,
    use: {
        baseURL: "http://127.0.0.1:8096",
        channel: "chrome",
        headless: true,
        ignoreHTTPSErrors: true,
        viewport: { width: 1456, height: 806 },
    },
    webServer: {
        command:
            "herd php artisan migrate --force --no-interaction && herd php artisan serve --host=127.0.0.1 --port=8096 --no-reload",
        url: "http://127.0.0.1:8096/login",
        reuseExistingServer: false,
        timeout: 30000,
        env: {
            APP_ENV: "testing",
            DB_CONNECTION: "sqlite",
            DB_DATABASE: "/tmp/stream-assets-transcribe-integration.sqlite",
            SESSION_DRIVER: "file",
            SESSION_SECURE_COOKIE: "false",
            CACHE_STORE: "array",
            BROADCAST_CONNECTION: "null",
        },
    },
});
