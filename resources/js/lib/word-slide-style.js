const hex = (value, fallback) =>
    /^#[0-9a-f]{6}$/i.test(value || "") ? value : fallback;
const mix = (first, second, amount) =>
    "#" +
    [1, 3, 5]
        .map((index) =>
            Math.round(
                parseInt(first.slice(index, index + 2), 16) * (1 - amount) +
                    parseInt(second.slice(index, index + 2), 16) * amount,
            )
                .toString(16)
                .padStart(2, "0"),
        )
        .join("");
function luminance(colour) {
    const values = [1, 3, 5]
        .map((index) => parseInt(colour.slice(index, index + 2), 16) / 255)
        .map((value) =>
            value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4,
        );
    return values[0] * 0.2126 + values[1] * 0.7152 + values[2] * 0.0722;
}
export function slidePalette(settings = {}) {
    const primary = hex(settings.primary, "#0f2b6a"),
        accent = hex(settings.accent, "#9bb202"),
        dark = settings.appearance === "dark";
    const paper = dark
        ? mix(primary, "#000000", 0.6)
        : mix(primary, "#ffffff", 0.975);
    const ink = dark
        ? mix(primary, "#ffffff", 0.94)
        : mix(primary, "#000000", 0.57);
    let overlay = 0.64;
    while (overlay < 0.98) {
        const image = mix(paper, ink, 1 - overlay);
        if (
            (Math.max(luminance(ink), luminance(image)) + 0.05) /
                (Math.min(luminance(ink), luminance(image)) + 0.05) >=
            5.5
        )
            break;
        overlay += 0.02;
    }
    return {
        "--slide-paper": paper,
        "--slide-ink": ink,
        "--slide-accent": accent,
        "--slide-muted": mix(ink, paper, 0.26),
        "--slide-rule": mix(ink, paper, 0.79),
        "--slide-tint": mix(paper, primary, dark ? 0.23 : 0.08),
        "--slide-overlay": `${Math.round(overlay * 100)}%`,
    };
}
export const runsText = (block) =>
    (block?.runs || []).map((run) => run.text).join("");
