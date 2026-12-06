import { defineConfig } from "@playwright/test";
import songImport from "./playwright.song-import.config.js";

export default defineConfig({
    ...songImport,
    webServer: {
        ...songImport.webServer,
        env: {
            ...songImport.webServer.env,
            DB_CONNECTION: "mysql",
            DB_DATABASE: "newtribes_graphics_browser_test",
            DB_HOST: "127.0.0.1",
            DB_PORT: "3306",
            DB_USERNAME: "root",
            DB_PASSWORD: "",
            DB_URL: "",
            DB_SOCKET: "",
        },
    },
});
