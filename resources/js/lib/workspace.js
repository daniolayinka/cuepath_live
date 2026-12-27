import { ref, reactive, watch, onBeforeUnmount } from "vue";
import { migrateBrowserKey } from "./browser-storage";
export function useWorkspace(user) {
    const storageStatus = ref("idle");
    const previous = `cuepath.workspace.v2.${encodeURIComponent(user?.id ?? user?.email ?? "operator")}`;
    const key =
        previous +
        ".workspace-" +
        encodeURIComponent(user?.workspace_id ?? user?.id);
    if (user?.is_owner)
        migrateBrowserKey(
            previous,
            previous.slice(previous.indexOf(".workspace.")),
        );
    let saved;
    try {
        saved = JSON.parse(
            localStorage.getItem(key) ??
                (user?.is_owner ? localStorage.getItem(previous) : null),
        );
    } catch {
        /* Storage may be unavailable. */
    }
    const state = reactive({
        activeKind: "lower_third",
        sections: {},
        items: {},
        forms: {},
        bible: {},
        ...(saved?.version === 2 ? saved : {}),
    });
    let timer;
    function flush() {
        clearTimeout(timer);
        try {
            localStorage.setItem(key, JSON.stringify({ ...state, version: 2 }));
            storageStatus.value = "saved";
            return true;
        } catch {
            storageStatus.value = "failed";
            return false;
        }
    }
    watch(
        state,
        () => {
            storageStatus.value = "pending";
            clearTimeout(timer);
            timer = setTimeout(flush, 150);
        },
        { deep: true },
    );
    window.addEventListener("pagehide", flush);
    onBeforeUnmount(() => {
        flush();
        window.removeEventListener("pagehide", flush);
    });
    return { state, flush, storageStatus };
}
export function uuid() {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, (byte) =>
        byte.toString(16).padStart(2, "0"),
    ).join("");
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
export function identifyEntries(entries = [], previous = [], field = "text") {
    const unused = [...previous];
    return entries.map((entry) => {
        const index = unused.findIndex((old) => old[field] === entry[field]);
        const old = index < 0 ? null : unused.splice(index, 1)[0];
        return { ...entry, id: entry.id || old?.id || uuid() };
    });
}
export function identifiedItem(item, previous) {
    return {
        ...item,
        people: identifyEntries(
            item.people || [],
            previous?.people || [],
            "name",
        ),
        excerpts: identifyEntries(
            item.excerpts || [],
            previous?.excerpts || [],
            "body",
        ),
        sections: identifyEntries(
            item.sections || [],
            previous?.sections || [],
        ),
    };
}
export function moveEntry(entries, from, to) {
    const result = [...entries];
    if (
        from === to ||
        from < 0 ||
        to < 0 ||
        from >= result.length ||
        to >= result.length
    )
        return result;
    result.splice(to, 0, result.splice(from, 1)[0]);
    return result;
}
export function sameGraphic(first, second) {
    if (!first || !second) return false;
    return [
        "kind",
        "name",
        "subtitle",
        "body",
        "reference",
        "layout",
        "background",
        "foreground",
        "accent",
        "logo_url",
        "font_size",
    ].every((key) => (first[key] || "") === (second[key] || ""));
}
