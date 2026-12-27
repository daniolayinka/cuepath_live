export function verseLabel(verse) {
    return verse.end ? `${verse.number}–${verse.end}` : String(verse.number);
}

// Preview the currently loaded source chapter; publication still uses server-verified text.
export function bibleSlides(
    passage,
    numbers,
    config,
    translation,
    logos = [],
    second = null,
) {
    if (second) {
        return [...numbers]
            .sort((a, b) => a - b)
            .map((number) => {
                const [left] = bibleSlides(
                    passage,
                    [number],
                    config,
                    translation,
                    logos,
                );
                const [right] = bibleSlides(
                    second.passage,
                    [number],
                    config,
                    second.label,
                    logos,
                );
                return {
                    ...left,
                    columns: [left, right].map(
                        ({ body, reference, copyright }) => ({
                            body,
                            reference,
                            copyright,
                        }),
                    ),
                };
            });
    }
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
            if (last && last[1] + 1 === verse.number)
                last[1] = verse.end ?? verse.number;
            else ranges.push([verse.number, verse.end ?? verse.number]);
        }
        return {
            kind: "bible",
            ...config,
            logo_url:
                logos.find((logo) => logo.id === Number(config.logo_id))?.url ||
                null,
            body: page
                .map((verse) => `${verseLabel(verse)} ${verse.text}`)
                .join("\n"),
            reference: `${passage.reference}:${ranges.map(([from, to]) => (from === to ? from : `${from}–${to}`)).join(", ")} · ${translation}`,
            copyright: passage.copyright,
            fums_token: passage.fums_token,
        };
    });
}
