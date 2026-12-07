import config from "./playwright.song-import.config.js";
export default {
    ...config,
    timeout: 90000,
    testMatch: [
        "operator-workspace.spec.js",
        "song-import.spec.js",
        "library-editor.spec.js",
    ],
};
