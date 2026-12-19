import { test } from "node:test";
import assert from "node:assert/strict";
import {
    savedGroupContent,
    snapshotFor,
} from "../../resources/js/lib/graphics.js";

test("saving the active group updates the selected card and Preview by entry ID", () => {
    const active = {
        id: 153,
        kind: "lower_third",
        config: { background: "#123456" },
        people: [
            { id: "a", name: "First" },
            { id: "b", name: "Speaker", subtitle: "Old organisation" },
        ],
    };
    const live = snapshotFor(active, 0, 1);
    const saved = {
        ...active,
        config: {},
        people: [
            { ...active.people[1], subtitle: "New organisation" },
            active.people[0],
        ],
    };
    const { content, index } = savedGroupContent(active, saved, 1);
    const draft = { ...active, ...content };
    assert.equal(index, 0);
    assert.equal(draft.people[index].subtitle, "New organisation");
    assert.equal(snapshotFor(draft, 0, index).subtitle, "New organisation");
    assert.equal(draft.config.background, "#123456");
    assert.equal(live.subtitle, "Old organisation");
    assert.equal(savedGroupContent({ ...active, id: 154 }, saved, 1), null);
    assert.equal(
        savedGroupContent(active, { ...saved, people: [] }, 1).index,
        0,
    );
});

test("excerpt content reconciles, while a song save stays independent", () => {
    const active = {
        id: 1,
        kind: "excerpt",
        excerpts: [{ id: "e", body: "Original" }],
    };
    const saved = { ...active, excerpts: [{ id: "e", body: "Revision" }] };
    assert.equal(
        savedGroupContent(active, saved, 0).content.excerpts[0].body,
        "Revision",
    );
    const song = { id: 1, kind: "song" };
    assert.equal(savedGroupContent(song, song, 0), null);
});
