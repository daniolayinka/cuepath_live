const normalise = (value) => value.toLowerCase().replace(/[.\s]/g, "");
const aliases = {
    GEN: ["gn"],
    EXO: ["ex", "exod"],
    PSA: ["ps", "psalm", "psalms"],
    PRO: ["pr", "prov"],
    SNG: ["song", "songofsolomon", "songofsongs", "sos"],
    ECC: ["eccl"],
    JHN: ["john", "jn", "joh"],
    PHP: ["phil"],
    JAS: ["jas", "jm"],
    "1JN": ["1jn"],
    "2JN": ["2jn"],
    "3JN": ["3jn"],
};
export function referenceSuggestions(query, books) {
    const match = query
        .trim()
        .match(
            /^((?:[1-3]\s*)?[\p{L}][\p{L}\p{M} .’\x27-]*?)\s*(?:(\d+)(?:\s*[:\s]\s*(\d+(?:\s*[-–]\s*\d+)?(?:\s*,\s*\d+(?:\s*[-–]\s*\d+)?)*))?)?$/iu,
        );
    if (!match) return [];
    const prefix = normalise(match[1]);
    const number = match[2] ? Number(match[2]) : null;
    const verses = [];
    if (match[3]) {
        for (const part of match[3].trim().split(/\s*,\s*/)) {
            const [from, end] = part.split(/\s*[-–]\s*/).map(Number);
            const to = end ?? from;
            if (!from || from > to || to > 200 || to - from > 199) return [];
            for (let verse = from; verse <= to; verse++) verses.push(verse);
        }
    }
    const matches = books.filter((book) =>
        [book.name, book.id, ...(aliases[book.id] || [])].some((name) =>
            normalise(name).startsWith(prefix),
        ),
    );
    const exact = matches.filter((book) =>
        [book.name, book.id, ...(aliases[book.id] || [])].some(
            (name) => normalise(name) === prefix,
        ),
    );
    return (exact.length ? exact : matches)
        .flatMap((book) => {
            const chapters =
                number === null
                    ? book.chapters.slice(0, 1)
                    : book.chapters.filter(
                          (chapter) => chapter.number === number,
                      );
            return chapters.map((chapter) => ({
                id: `${chapter.id}:${match[3]?.trim() || ""}`,
                name: `${book.name} ${chapter.number}${match[3] ? ":" + match[3].trim().replace(/\s/g, "") : ""}`,
                book: book.id,
                chapter: chapter.id,
                selected: [...new Set(verses)],
            }));
        })
        .slice(0, 8);
}
