// Preview the currently loaded source chapter; publication still uses server-verified text.
export function bibleSlides(passage, numbers, config, translation, logos = []) {
    const budget = Math.floor(
        ({ quarter: 190, left: 350, right: 350 }[config.layout] || 700) *
            Math.min(1.5, 86 / config.font_size),
    );
    const pages = [];
    let page = [],
        length = 0;
    for (const number of [...numbers].sort((a, b) => a - b)) {
        const verse = passage.verses.find((verse) => verse.number === number);
        if (!verse)
            throw new Error(
                "One of the selected verses is not available in this chapter.",
            );
        const size = [...verse.text].length + 5;
        if (page.length && length + size > budget) {
            pages.push(page);
            page = [];
            length = 0;
        }
        page.push(verse);
        length += size;
    }
    if (page.length) pages.push(page);
    return pages.map((page) => {
        const ranges = [];
        for (const verse of page) {
            const last = ranges.at(-1);
            if (last && last[1] + 1 === verse.number) last[1] = verse.number;
            else ranges.push([verse.number, verse.number]);
        }
        return {
            kind: "bible",
            ...config,
            logo_url:
                logos.find((logo) => logo.id === Number(config.logo_id))?.url ||
                null,
            body: page
                .map((verse) => `${verse.number} ${verse.text}`)
                .join("\n"),
            reference: `${passage.reference}:${ranges.map(([from, to]) => (from === to ? from : `${from}–${to}`)).join(", ")} · ${translation}`,
            copyright: passage.copyright,
            fums_token: passage.fums_token,
        };
    });
}
