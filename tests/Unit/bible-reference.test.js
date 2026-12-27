import test from "node:test";
import assert from "node:assert/strict";
import { referenceSuggestions } from "../../resources/js/lib/bibleReference.js";
const book = (id, name, count) => ({
    id,
    name,
    chapters: Array.from({ length: count }, (_, i) => ({
        id: `${id}.${i + 1}`,
        number: i + 1,
    })),
});
const books = [
    book("GEN", "Genesis", 50),
    book("JHN", "John", 21),
    book("1CO", "1 Corinthians", 16),
    book("1JN", "1 John", 5),
    book("PSA", "Psalms", 150),
];
test("Accepts colon, space, compact and numbered book references with ranges", () => {
    for (const q of ["Gen 2:5", "gen 2 5", "gen2:5"])
        assert.deepEqual(referenceSuggestions(q, books)[0].selected, [5]);
    assert.deepEqual(
        referenceSuggestions("1 cor 13 4-7", books)[0].selected,
        [4, 5, 6, 7],
    );
    assert.equal(referenceSuggestions("Jn 3 16", books)[0].book, "JHN");
    assert.equal(referenceSuggestions("1 John 2:3", books)[0].book, "1JN");
    assert.deepEqual(
        referenceSuggestions("John 3:16–18,20", books)[0].selected,
        [16, 17, 18, 20],
    );
});
test("Suggests chapter navigation without silently changing a requested chapter or verse", () => {
    assert.equal(referenceSuggestions("gen", books)[0].name, "Genesis 1");
    assert.deepEqual(referenceSuggestions("Gen 2:56", books)[0].selected, [56]);
    for (const q of [
        "Gen 51",
        "Gen 2:0",
        "Gen 2:9-2",
        "Gen 2:999",
        "unknown 3:5",
        "<script>",
    ])
        assert.deepEqual(referenceSuggestions(q, books), []);
});

test("Finds translated book names and their shared USFM reference", () => {
    const local = [book("JHN", "Jọn", 21)];
    for (const query of ["Jọn 3:17", "John 3:17", "JHN 3:17"]) {
        const [suggestion] = referenceSuggestions(query, local);
        assert.equal(suggestion.chapter, "JHN.3");
        assert.deepEqual(suggestion.selected, [17]);
    }
});
