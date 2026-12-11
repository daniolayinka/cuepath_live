import { ref, watch } from "vue";
import { readBrowserValue } from "./browser-storage";

export function useAdminTheme() {
    const savedTheme = readBrowserValue("cuepath-theme", "-theme");
    const theme = ref(
        ["light", "dark", "aurora"].includes(savedTheme) ? savedTheme : "light",
    );
    watch(
        theme,
        (value) => {
            try {
                localStorage.setItem("cuepath-theme", value);
            } catch {
                /* Appearance still changes when browser storage is unavailable. */
            }
        },
        { immediate: true },
    );
    return theme;
}
