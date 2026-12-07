import { defineConfig } from "@playwright/test";
export default defineConfig({
    testDir: "./tests/Browser",
    testMatch: "ticker.spec.js",
    workers: 1,
    timeout: 30000,
    use: {
        baseURL: "http://127.0.0.1:8098",
        channel: "chrome",
        headless: true,
        ignoreHTTPSErrors: true,
        trace: "retain-on-failure",
        viewport: { width: 1456, height: 806 },
    },
    webServer: {
        command:
            "herd php artisan migrate --force --no-interaction && herd php artisan serve --host=127.0.0.1 --port=8098 --no-reload",
        url: "http://127.0.0.1:8098/login",
        reuseExistingServer: false,
        timeout: 30000,
        env: {
            APP_ENV: "testing",
            APP_URL: "http://127.0.0.1:8098",
            DB_CONNECTION: "sqlite",
            DB_DATABASE: "/tmp/stream-assets-ticker-browser.sqlite",
            SESSION_DRIVER: "file",
            SESSION_SECURE_COOKIE: "false",
            CACHE_STORE: "array",
            BROADCAST_CONNECTION: "null",
        },
    },
});
