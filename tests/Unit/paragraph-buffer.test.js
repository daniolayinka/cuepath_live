import { test } from "node:test";
import assert from "node:assert/strict";
import { createParagraphBuffer } from "../../resources/js/lib/paragraph-buffer.js";
function harness(seed = null) {
    const values = new Map(seed ? [["draft", JSON.stringify(seed)]] : []);
    const storage = {
        getItem: (k) => values.get(k),
        setItem: (k, v) => values.set(k, v),
        removeItem: (k) => values.delete(k),
    };
    const jobs = new Map(),
        commits = [];
    let time = 0,
        sequence = 0,
        draft;
    const opts = {
        key: "draft",
        storage,
        now: () => time,
        schedule: (fn, ms) => {
            const id = ++sequence;
            jobs.set(id, { at: time + ms, fn });
            return id;
        },
        cancel: (id) => jobs.delete(id),
        commit: (e) => commits.push(e),
        changed: (d) => (draft = d),
    };
    const buffer = createParagraphBuffer(opts);
    const entry = (body, extras = {}) => ({
        id: crypto.randomUUID(),
        session_id: "session",
        groupId: "group",
        sequence: sequence++,
        captured_at: new Date(time).toISOString(),
        language: "en-US",
        body,
        ...extras,
    });
    return {
        buffer,
        commits,
        values,
        storage,
        entry,
        get draft() {
            return draft;
        },
        tick(ms) {
            time += ms;
            for (const [id, job] of [...jobs])
                if (job.at <= time) {
                    jobs.delete(id);
                    job.fn();
                }
        },
    };
}
test("short pauses and separate final results stay in one paragraph", () => {
    const h = harness();
    h.buffer.add(h.entry("First thought"));
    h.tick(2000);
    h.buffer.add(h.entry("and its continuation."));
    assert.equal(h.draft.body, "First thought and its continuation.");
    assert.equal(h.commits.length, 0);
    h.tick(7999);
    assert.equal(h.commits.length, 0);
    h.tick(1);
    assert.equal(h.commits.length, 1);
    assert.equal(h.values.size, 0);
});
test("ongoing interim speech extends the pause window", () => {
    const h = harness();
    h.buffer.add(h.entry("Speaking"));
    h.tick(7000);
    h.buffer.touch();
    h.tick(7000);
    h.buffer.add(h.entry("continuously."));
    assert.equal(h.commits.length, 0);
    h.buffer.flush();
    assert.equal(h.commits[0].body, "Speaking continuously.");
});
test("manual breaks and stopped capture preserve paragraphs without further appends", () => {
    const h = harness();
    h.buffer.add(h.entry("One."));
    h.buffer.flush();
    const first = { ...h.commits[0] };
    h.buffer.add(h.entry("Two."));
    h.buffer.dispose();
    assert.equal(h.commits.length, 2);
    assert.deepEqual(h.commits[0], first);
});
test("confirmed draft survives reload and recovers with its original id", () => {
    const h = harness();
    const entry = h.entry("Recover me.");
    h.buffer.add(entry);
    const recovered = harness(JSON.parse(h.values.get("draft")));
    recovered.buffer.recover();
    assert.equal(recovered.commits[0].body, entry.body);
    assert.equal(recovered.commits[0].id, entry.id);
    assert.equal(recovered.values.size, 0);
    h.buffer.dispose();
});
test("session or group changes do not mix speakers or destinations", () => {
    const h = harness();
    h.buffer.add(h.entry("Group one."));
    h.buffer.add(h.entry("Group two.", { groupId: "two" }));
    assert.equal(h.commits[0].groupId, "group");
    assert.equal(h.draft.groupId, "two");
    h.buffer.dispose();
});
test("long speech breaks at a sentence after 100 words or at the 140 word limit", () => {
    const h = harness();
    h.buffer.add(h.entry(Array(100).fill("word").join(" ") + "."));
    assert.equal(h.commits.length, 1);
    h.buffer.add(h.entry(Array(140).fill("word").join(" ")));
    assert.equal(h.commits.length, 2);
});
test("draft storage failure is reported without discarding the text", () => {
    let durable, draft, committed;
    const b = createParagraphBuffer({
        key: "draft",
        storage: {
            getItem() {
                throw Error();
            },
            setItem() {
                throw Error();
            },
            removeItem() {
                throw Error();
            },
        },
        changed: (d, v) => {
            draft = d;
            durable = v;
        },
        commit: (e) => (committed = e),
    });
    b.add({ id: "id", session_id: "s", groupId: "g", body: "Keep me." });
    assert.equal(durable, false);
    assert.equal(draft.body, "Keep me.");
    b.dispose();
    assert.equal(committed.body, "Keep me.");
});
