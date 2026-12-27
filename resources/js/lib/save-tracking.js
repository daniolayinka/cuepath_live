import { ref } from "vue";

export const saveStatus = ref("");
export const liveUncertain = ref(false);
const active = new Set();
let scope, timer;
function outstanding() {
    for (let index = 0; index < localStorage.length; index++)
        if (localStorage.key(index)?.startsWith(scope)) return true;
    return false;
}
const uncertain =
    "Save unconfirmed. Retry from the editor to check the saved item.";
export function configureSaveTracking(user) {
    clearTimeout(timer);
    scope =
        user?.id && `cuepath.save.${user.workspace_id ?? user.id}.${user.id}.`;
    try {
        saveStatus.value = scope && outstanding() ? uncertain : "";
    } catch {
        saveStatus.value = "Draft storage unavailable on this device.";
    }
    try {
        liveUncertain.value =
            !!scope &&
            sessionStorage.getItem("live-uncertain." + scope) === "1";
    } catch {
        liveUncertain.value = false;
    }
}
export function confirmLiveChecked() {
    liveUncertain.value = false;
    try {
        sessionStorage.removeItem("live-uncertain." + scope);
    } catch {}
}
export async function trackedRequest(url, method, body, send) {
    const saving =
        scope &&
        ["POST", "PUT", "PATCH"].includes(method) &&
        /^\/studio\/(items|ticker\/groups)(\/[a-zA-Z0-9-]+)?(\/(group-content|content|appearance))?$/.test(
            url,
        );
    const live = scope && method !== "GET" && /\/live(?:\/|$)/.test(url);
    if (!saving && !live) return send();
    const key = scope + method + url;
    let id;
    if (saving) {
        if (active.has(key)) throw new Error("A save is already in progress.");
        try {
            id = localStorage.getItem(key) || crypto.randomUUID();
            localStorage.setItem(key, id);
        } catch {
            throw new Error(
                "Browser storage is unavailable. Keep your draft open and enable local storage before saving.",
            );
        }
        active.add(key);
        clearTimeout(timer);
        saveStatus.value = "Saving changes…";
    }
    try {
        const result = await send(id);
        if (saving) {
            localStorage.removeItem(key);
            saveStatus.value = outstanding()
                ? uncertain
                : "Changes saved to CuePath.";
            if (!outstanding())
                timer = setTimeout(() => {
                    if (!active.size) saveStatus.value = "";
                }, 3500);
        }

        return result;
    } catch (error) {
        if (saving) {
            clearTimeout(timer);
            if (error.status && error.status < 500) {
                localStorage.removeItem(key);
                saveStatus.value =
                    error.status === 409
                        ? error.message
                        : "Save rejected. Review the editor message.";
            } else saveStatus.value = uncertain;
        }
        if (live && (!error.status || error.status >= 500)) {
            liveUncertain.value = true;
            try {
                sessionStorage.setItem("live-uncertain." + scope, "1");
            } catch {}
        }
        throw error;
    } finally {
        if (saving) active.delete(key);
    }
}
