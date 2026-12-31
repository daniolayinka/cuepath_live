import { ref } from "vue";

export const saveStatus = ref("");
export const liveUncertain = ref(false);
const active = new Set();
let scope, timer;
function pendingKeys() {
    const keys = [];
    for (let index = 0; index < localStorage.length; index++) {
        const key = localStorage.key(index);
        if (scope && key?.startsWith(scope)) keys.push(key);
    }
    return keys;
}
async function checkReceipts(keys, check) {
    const originalScope = scope;
    await Promise.all(keys.map(async (key) => {
        if (active.has(key)) return;
        try {
            const id = localStorage.getItem(key);
            const result = await check(id);
            if (result?.confirmed === true && scope === originalScope &&
                !active.has(key) && localStorage.getItem(key) === id) {
                localStorage.removeItem(key);
            }
        } catch {
            // Keep the receipt for the next check if the server is unreachable.
        }
    }));
    if (scope === originalScope && saveStatus.value === uncertain && !pendingKeys().length) {
        saveStatus.value = "";
    }
}
const uncertain =
    "Save unconfirmed. Retry from the editor to check the saved item.";
export function configureSaveTracking(user, check) {
    clearTimeout(timer);
    scope =
        user?.id && `cuepath.save.${user.workspace_id ?? user.id}.${user.id}.`;
    try {
        const pending = pendingKeys();
        saveStatus.value = pending.length ? uncertain : "";
        if (pending.length && check) void checkReceipts(pending, check);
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
            const pending = pendingKeys();
            saveStatus.value = pending.some((key) => !active.has(key))
                ? uncertain
                : pending.length ? "Saving changes…" : "Changes saved to CuePath.";
            if (!pending.length)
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
