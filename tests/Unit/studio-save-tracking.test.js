import test from "node:test";
import assert from "node:assert/strict";
import {
    configureSaveTracking,
    trackedRequest,
    liveUncertain,
    saveStatus,
} from "../../resources/js/lib/save-tracking.js";

test("retry retains the scoped receipt across reload; reconnect never repeats Live", async () => {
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
    assert.equal(map.size, 0);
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
