import { defineConfig } from "@playwright/test";
export default defineConfig({
    testDir: "./tests/Browser",
    testMatch: "team.spec.js",
    workers: 1,
    timeout: 90000,
    use: {
        baseURL: "http://127.0.0.1:8095",
        channel: "chrome",
        headless: true,
        viewport: { width: 1456, height: 806 },
        trace: "retain-on-failure",
    },
    webServer: {
        command:
            "herd php artisan migrate --force --no-interaction && herd php artisan serve --host=127.0.0.1 --port=8095 --no-reload",
        url: "http://127.0.0.1:8095/login",
        reuseExistingServer: false,
        env: {
            APP_ENV: "testing",
            APP_URL: "http://127.0.0.1:8095",
            DB_CONNECTION: "sqlite",
            DB_DATABASE: "/tmp/stream-assets-team-browser.sqlite",
            SESSION_DRIVER: "file",
            SESSION_SECURE_COOKIE: "false",
            CACHE_STORE: "array",
            BROADCAST_CONNECTION: "null",
        },
    },
});
