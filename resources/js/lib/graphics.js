export const screenFormats = [
    ["full", "Fullscreen"],
    ["left", "Left half"],
    ["right", "Right half"],
    ["quarter", "Lower quarter"],
];
export function blankItem(kind, brand = {}) {
    return {
        id: null,
        kind,
        title: "",
        config: {
            name: "",
            subtitle: "",
            body: "",
            reference: "",
            template: "logo",
            layout: kind === "lower_third" ? "lower" : "full",
            background: brand.background || "#172239",
            foreground: brand.foreground || "#FFFFFF",
            accent: brand.accent || "#B89A5A",
            logo_id: brand.logo_id || null,
            font_size: kind === "lower_third" ? 80 : 86,
        },
        sections: [],
        ...(kind === "song" ? { lyrics: "", artist: "" } : {}),
        people: [],
        excerpts: [],
    };
}
export function copy(value) {
    return JSON.parse(JSON.stringify(value));
}
export function splitLyrics(lyrics = "") {
    return lyrics
        .replace(/\r\n?/g, "\n")
        .trim()
        .split(/\n(?:[\t ]*\n)+/)
        .filter((text) => text.trim())
        .map((text, index) => ({
            label: `Slide ${index + 1}`,
            text: text.trim(),
        }));
}
export function songLyrics(item) {
    return (
        item.lyrics ??
        (item.sections || [])
            .map((section) => section.text || "")
            .filter((text) => text.trim())
            .join("\n\n")
    );
}
export function songSlides(item) {
    const remaining = [...(item.sections || [])];
    return [
        {
            id: "title",
            label: "Title & artist",
            text: item.title || "Song title",
            reference: item.artist || "",
        },
        ...splitLyrics(songLyrics(item)).map((section) => {
            const index = remaining.findIndex(
                (stored) => stored.text === section.text,
            );
            const stored = index < 0 ? null : remaining.splice(index, 1)[0];
            return { ...section, id: stored?.id, reference: "" };
        }),
    ];
}
export function snapshotFor(item, section = 0, entry = 0) {
    const { kind, config } = item;
    return {
        kind,
        ...config,
        ...(kind === "lower_third" && Array.isArray(item.people)
            ? {
                  name: item.people[entry]?.name || "",
                  subtitle: item.people[entry]?.subtitle || "",
              }
            : {}),
        ...(kind === "excerpt" && Array.isArray(item.excerpts)
            ? {
                  body: item.excerpts[entry]?.body || "",
                  reference: item.excerpts[entry]?.reference || "",
              }
            : {}),
        ...(kind === "song"
            ? {
                  body: songSlides(item)[section]?.text || "",
                  reference: songSlides(item)[section]?.reference || "",
              }
            : {}),
    };
}
export function fitsText(text, width, height, max = 86, min = 24) {
    if (typeof document === "undefined") return max;
    const ctx = document.createElement("canvas").getContext("2d");
    for (let size = max; size >= min; size -= 2) {
        ctx.font = `600 ${size}px Arial`;
        let lines = 0;
        for (const paragraph of String(text || "").split("\n")) {
            let line = "";
            lines++;
            for (const word of paragraph.split(/\s+/)) {
                const candidate = line ? `${line} ${word}` : word;
                if (ctx.measureText(candidate).width > width) {
                    if (line) lines++;
                    if (ctx.measureText(word).width > width)
                        lines +=
                            Math.ceil(ctx.measureText(word).width / width) - 1;
                    line = word;
                } else line = candidate;
            }
        }
        if (lines * size * 1.3 <= height) return size;
    }
    return min;
}
