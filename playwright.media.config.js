import { defineConfig } from "@playwright/test";
export default defineConfig({
    testDir: "./tests/Browser",
    testMatch: "media.spec.js",
    workers: 1,
    timeout: 45000,
    use: {
        baseURL: "http://127.0.0.1:8093",
        channel: "chrome",
        headless: true,
        viewport: { width: 1456, height: 806 },
        trace: "retain-on-failure",
    },
    webServer: [
        {
            command: "node tests/Browser/r2-fixture-server.mjs",
            url: "http://127.0.0.1:8094/health",
            reuseExistingServer: false,
        },
        {
            command:
                "herd php artisan migrate --force --no-interaction && herd php artisan serve --host=127.0.0.1 --port=8093 --no-reload",
            url: "http://127.0.0.1:8093/login",
            reuseExistingServer: false,
            env: {
                APP_ENV: "testing",
                DB_CONNECTION: "sqlite",
                DB_DATABASE: "/tmp/stream-assets-media-browser.sqlite",
                SESSION_DRIVER: "file",
                SESSION_SECURE_COOKIE: "false",
                CACHE_STORE: "array",
                BROADCAST_CONNECTION: "null",
                R2_ENDPOINT: "http://127.0.0.1:8094",
                R2_BUCKET: "test-media",
                R2_ACCESS_KEY_ID: "test-access-key",
                R2_SECRET_ACCESS_KEY: "test-secret",
                APP_URL: "http://127.0.0.1:8093",
            },
        },
    ],
});
