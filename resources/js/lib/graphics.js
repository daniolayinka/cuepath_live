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
    const sections = [];
    let lines = [],
        label = null;
    function flush() {
        let text = lines.join("\n").trim();
        lines = [];
        if (!text) return;
        let part = 0;
        while (text) {
            const characters = [...text];
            let end = Math.min(1200, characters.length);
            if (characters.length > 1200) {
                const head = characters.slice(0, 1201);
                let boundary = head.lastIndexOf("\n");
                if (boundary < 300) boundary = head.lastIndexOf(" ");
                if (boundary > 0) end = boundary;
                else end = characters.length;
            }
            const body = characters.slice(0, end).join("").trim();
            text = characters.slice(end).join("").trimStart();
            part++;
            sections.push({
                label: label
                    ? label + (part > 1 ? ` (${part})` : "")
                    : `Slide ${sections.length + 1}`,
                text: body,
            });
        }
        label = null;
    }
    for (const line of lyrics
        .replace(/\r\n?/g, "\n")
        .replace(/\[force-verse-break\]/gi, "\n\n")
        .split("\n")) {
        const match = line.match(
            /^\s*\[?(Verse(?:\s+\d+)?|Chorus(?:\s+\d+)?|Pre[- ]chorus(?:\s+\d+)?|Bridge(?:\s+\d+)?|Refrain|Intro|Outro|Tag|Ending)\]?:?\s*$/i,
        );
        if (match) {
            flush();
            label = match[1].trim();
        } else if (!line.trim()) flush();
        else lines.push(line);
    }
    flush();
    return sections;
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
export function savedGroupContent(active, saved, selectedIndex) {
    if (active.id !== saved.id || active.kind !== saved.kind) return null;
    const field = { lower_third: "people", excerpt: "excerpts" }[saved.kind];
    if (!field) return null;

    const rows = saved[field];
    const selectedId = active[field]?.[selectedIndex]?.id;
    const position = rows.findIndex((row) => row.id === selectedId);
    return {
        content: {
            title: saved.title,
            [field]: rows,
            updated_at: saved.updated_at,
        },
        index:
            position >= 0
                ? position
                : Math.max(0, Math.min(selectedIndex, rows.length - 1)),
    };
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
