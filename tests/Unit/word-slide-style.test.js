import { splitOverflowSlide } from "../../resources/js/lib/word-slide-pagination.js";
import test from "node:test";
import assert from "node:assert/strict";
import {
    slidePalette,
    runsText,
} from "../../resources/js/lib/word-slide-style.js";
const lum = (hex) => {
    const values = [1, 3, 5]
        .map((index) => parseInt(hex.slice(index, index + 2), 16) / 255)
        .map((value) =>
            value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4,
        );
    return values[0] * 0.2126 + values[1] * 0.7152 + values[2] * 0.0722;
};
test("account colours keep readable text in both appearances, including extreme choices", () => {
    for (const primary of [
        "#0f2b6a",
        "#ffffff",
        "#000000",
        "#ff00ff",
        "#ffff00",
        "#223344",
    ]) {
        for (const appearance of ["light", "dark"]) {
            const settings = { primary, accent: "#9bb202", appearance };
            const palette = slidePalette(settings);
            const ink = lum(palette["--slide-ink"]),
                paper = lum(palette["--slide-paper"]);
            assert.ok(
                (Math.max(ink, paper) + 0.05) / (Math.min(ink, paper) + 0.05) >=
                    4.5,
            );
            assert.deepEqual(settings, {
                primary,
                accent: "#9bb202",
                appearance,
            });
            assert.equal(palette["--slide-accent"], "#9bb202");
        }
    }
});
test("invalid values cannot become CSS expressions", () => {
    const palette = slidePalette({
        primary: "url(https://example.test)",
        accent: "var(--other)",
    });
    for (const [key, value] of Object.entries(palette))
        assert.match(
            value,
            key === "--slide-overlay" ? /^\d+%$/ : /^#[0-9a-f]{6}$/,
        );
});
test("reading slide text preserves unicode, whitespace and order", () => {
    assert.equal(
        runsText({
            runs: [{ text: "Ẹ káàbọ̀. ", bold: true }, { text: "欢迎\nNext" }],
        }),
        "Ẹ káàbọ̀. 欢迎\nNext",
    );
});

test("continuation preserves unicode graphemes, whitespace and emphasis", () => {
    const original = "Ẹ káàbọ̀ 👨‍👩‍👧‍👦 欢迎 ";
    const parts = splitOverflowSlide(
        {
            id: "a",
            title: "",
            layout: "content",
            blocks: [{ type: "text", runs: [{ text: original, bold: true }] }],
        },
        "b",
    );
    assert.equal(
        parts
            .flatMap((slide) => slide.blocks)
            .map(runsText)
            .join(""),
        original,
    );
    assert.ok(parts.every((slide) => slide.blocks[0].runs[0].bold));
    const before = parts[0].blocks[0].runs[0].text;
    assert.ok(!before.endsWith("\u200d"));
});

test("overflowing headings become readable content without fragmenting into tiny slide titles", () => {
    const title = "A complete heading with its original wording ".repeat(8);
    const parts = splitOverflowSlide(
        { id: "a", title, layout: "content", blocks: [] },
        "b",
    );
    assert.equal(parts.length, 1);
    assert.equal(parts[0].title, "");
    assert.equal(runsText(parts[0].blocks[0]), title);
    assert.equal(
        splitOverflowSlide(
            { id: "a", title: "at", layout: "content", blocks: [] },
            "b",
        ),
        null,
    );
});
test("paragraph splitting keeps whole words and exact source order", () => {
    const original = "one two three four five";
    const parts = splitOverflowSlide(
        {
            id: "a",
            title: "",
            layout: "content",
            blocks: [{ type: "text", runs: [{ text: original }] }],
        },
        "b",
    );
    assert.equal(
        parts.map((slide) => runsText(slide.blocks[0])).join(""),
        original,
    );
    assert.ok(
        parts.every(
            (slide) =>
                runsText(slide.blocks[0]).trim().split(/\s+/).length >= 2,
        ),
    );
});

test("a crowded title moves its complete body to a continuation before splitting words", () => {
    const body = {
        type: "text",
        runs: [{ text: "What is the way forward for everyone?" }],
    };
    const parts = splitOverflowSlide(
        {
            id: "a",
            title: "A title that needs its own slide",
            layout: "cover",
            blocks: [body],
        },
        "b",
    );
    assert.equal(parts[0].title, "A title that needs its own slide");
    assert.deepEqual(parts[0].blocks, []);
    assert.deepEqual(parts[1].blocks, [body]);
});

test("five continuation slides keep one presenter note section", () => {
    const slides = [{ id: "cover", section_id: "private-section", title: "", layout: "content",
        blocks: Array.from({ length: 5 }, (_, i) => ({ type: "text", runs: [{ text: String(i) }] })) }];
    while (slides.length < 5) {
        const index = slides.findIndex(slide => slide.blocks.length > 1);
        slides.splice(index, 1, ...splitOverflowSlide(slides[index], String(slides.length)));
    }
    assert.ok(slides.every(slide => slide.section_id === "private-section"));
    assert.equal(new Set(slides.map(slide => slide.id)).size, 5);
});
