import test from "node:test";
import assert from "node:assert/strict";
import {
    configureSaveTracking,
    trackedRequest,
    liveUncertain,
    saveStatus,
} from "../../resources/js/lib/save-tracking.js";

test.beforeEach(() => {
    const map = new Map();
    Object.defineProperty(globalThis, "localStorage", {
        configurable: true,
        value: {
            get length() {
                return map.size;
            },
            key: (i) => [...map.keys()][i],
            setItem: (k, v) => map.set(k, v),
            getItem: (k) => map.get(k),
            removeItem: (k) => map.delete(k),
        },
    });
});

test("retry retains the scoped receipt across reload; reconnect never repeats Live", async () => {
    const user = { id: 2, workspace_id: 8 };
    configureSaveTracking(user);
    let first;
    await assert.rejects(
        trackedRequest("/studio/items", "POST", {}, async (id) => {
            first = id;
            throw Error("lost reply");
        }),
    );
    configureSaveTracking({ ...user, workspace_id: 9 });
    assert.equal(saveStatus.value, "");
    configureSaveTracking(user);
    assert.match(saveStatus.value, /unconfirmed/);
    await trackedRequest("/studio/items", "POST", {}, async (id) =>
        assert.equal(id, first),
    );
    assert.equal(localStorage.length, 0);
    let commands = 0;
    await assert.rejects(
        trackedRequest("/studio/media/live", "POST", {}, async (id) => {
            assert.equal(id, undefined);
            commands++;
            throw Error("no acknowledgement");
        }),
    );
    assert.equal(liveUncertain.value, true);
    await trackedRequest("/output/test/state", "GET", null, async () => ({
        revision: 2,
    }));
    assert.equal(commands, 1);
    configureSaveTracking(user);
});

test("reload reconciles confirmed receipts without replaying a write and retains unknown saves", async () => {
    const user = { id: 2, workspace_id: 8 };
    const key = "cuepath.save.8.2.PATCH/studio/items/4/appearance";
    localStorage.setItem(key, "appearance-receipt");
    configureSaveTracking(user, async (id) => ({ confirmed: id === "other" }));
    await new Promise(setImmediate);
    assert.match(saveStatus.value, /unconfirmed/);
    assert.equal(localStorage.getItem(key), "appearance-receipt");
    configureSaveTracking(user, async (id) => ({ confirmed: id === "appearance-receipt" }));
    await new Promise(setImmediate);
    assert.equal(localStorage.getItem(key), undefined);
    assert.equal(saveStatus.value, "");
});

test("a simultaneous content save does not flag an active appearance request as unconfirmed", async () => {
    configureSaveTracking({ id: 2, workspace_id: 8 });
    let finish;
    const appearance = trackedRequest("/studio/items/4/appearance", "PATCH", {}, () =>
        new Promise((resolve) => { finish = resolve; }),
    );
    await trackedRequest("/studio/items/4/content", "PATCH", {}, async () => ({}));
    assert.equal(saveStatus.value, "Saving changes…");
    finish({});
    await appearance;
    assert.equal(saveStatus.value, "Changes saved to CuePath.");
    configureSaveTracking(null);
});
