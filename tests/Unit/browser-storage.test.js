import test from "node:test";
import assert from "node:assert/strict";
import {
    migrateBrowserKey,
    readBrowserValue,
} from "../../resources/js/lib/browser-storage.js";
function store(values) {
    const map = new Map(Object.entries(values));
    return {
        get length() {
            return map.size;
        },
        key(index) {
            return [...map.keys()][index] ?? null;
        },
        getItem(key) {
            return map.get(key) ?? null;
        },
        setItem(key, value) {
            map.set(key, value);
        },
        removeItem(key) {
            map.delete(key);
        },
    };
}
test("product rename preserves workspace drafts and removes the prior key", () => {
    const draft = JSON.stringify({
        version: 2,
        forms: { song: { lyrics: "Unsaved words" } },
    });
    const storage = store({
        "previous.workspace.v2.42": draft,
        "unrelated.preference": "keep",
    });
    migrateBrowserKey("cuepath.workspace.v2.42", ".workspace.v2.42", storage);
    assert.equal(storage.getItem("cuepath.workspace.v2.42"), draft);
    assert.equal(storage.getItem("previous.workspace.v2.42"), null);
    assert.equal(storage.getItem("unrelated.preference"), "keep");
});
test("a conflicting draft is preserved as a recovery copy rather than overwriting current work", () => {
    const storage = store({
        "previous.transcribe.draft.42": "older draft",
        "cuepath.transcribe.draft.42": "current draft",
    });
    migrateBrowserKey(
        "cuepath.transcribe.draft.42",
        ".transcribe.draft.42",
        storage,
    );
    assert.equal(
        storage.getItem("cuepath.transcribe.draft.42"),
        "current draft",
    );
    const backup = Array.from({ length: storage.length }, (_, i) =>
        storage.key(i),
    ).find((key) => key.startsWith("cuepath.recovered."));
    assert.equal(storage.getItem(backup), "older draft");
    assert.equal(storage.getItem("previous.transcribe.draft.42"), null);
});
test("failed writes leave the original draft intact and theme values carry forward", () => {
    const storage = store({ "previous.workspace.v2.42": "draft" });
    storage.setItem = () => {
        throw Error("Storage full");
    };
    migrateBrowserKey("cuepath.workspace.v2.42", ".workspace.v2.42", storage);
    assert.equal(storage.getItem("previous.workspace.v2.42"), "draft");
    assert.equal(
        readBrowserValue(
            "cuepath-theme",
            "-theme",
            store({ "previous-theme": "dark" }),
        ),
        "dark",
    );
});
