import test from "node:test";
import assert from "node:assert/strict";
import { splitLyrics, songSlides } from "../../resources/js/lib/graphics.js";
test("song labels and explicit verse breaks become separate lyric slides", () => {
    const lyrics =
        "[Verse 1]\nFirst line\nSecond line\n\n[Chorus]\nChorus line\n[force-verse-break]\nFinal line";
    assert.deepEqual(splitLyrics(lyrics), [
        { label: "Verse 1", text: "First line\nSecond line" },
        { label: "Chorus", text: "Chorus line" },
        { label: "Slide 3", text: "Final line" },
    ]);
    const item = {
        title: "Title",
        artist: "Artist",
        lyrics,
        sections: [{ id: "verse-id", text: "First line\nSecond line" }],
    };
    assert.equal(songSlides(item)[1].id, "verse-id");
    assert.equal(songSlides(item)[1].label, "Verse 1");
    assert.equal(item.lyrics, lyrics);
});
test("long imported lyrics are split without dropping words", () => {
    const body = "A saved lyric line ".repeat(200).trim();
    const sections = splitLyrics("[Chorus]\n" + body);
    assert.ok(sections.length > 1);
    assert.ok(sections.every((section) => [...section.text].length <= 1200));
    assert.equal(sections.map((section) => section.text).join(" "), body);
    assert.equal(sections[1].label, "Chorus (2)");
});
test("ordinary blank-line song slides keep the existing format", () => {
    assert.deepEqual(
        splitLyrics("First stanza\r\nline two\r\n\r\nSecond stanza"),
        [
            { label: "Slide 1", text: "First stanza\nline two" },
            { label: "Slide 2", text: "Second stanza" },
        ],
    );
});
