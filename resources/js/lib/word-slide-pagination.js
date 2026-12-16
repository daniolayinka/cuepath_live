import { runsText } from "./word-slide-style.js";

function divideRuns(runs) {
    const value = runsText({ runs });
    if (value.length < 2) return null;
    const graphemes = [
        ...new Intl.Segmenter(undefined, { granularity: "grapheme" }).segment(
            value,
        ),
    ];
    if (graphemes.length < 2) return null;
    let point = graphemes[Math.floor(graphemes.length / 2)].index;
    const space = value.lastIndexOf(" ", point);
    if (space > point / 2) point = space + 1;
    let offset = 0;
    const left = [],
        right = [];
    for (const run of runs) {
        const boundary = Math.max(0, Math.min(run.text.length, point - offset));
        if (boundary) left.push({ ...run, text: run.text.slice(0, boundary) });
        if (boundary < run.text.length)
            right.push({ ...run, text: run.text.slice(boundary) });
        offset += run.text.length;
    }
    return [left, right];
}
export function splitOverflowSlide(slide, id) {
    const next = {
        ...JSON.parse(JSON.stringify(slide)),
        id,
        title: "",
        layout: "content",
    };
    const first = JSON.parse(JSON.stringify(slide));
    if (
        first.title.length > 120 ||
        (!first.blocks.length && first.title.length > 1)
    ) {
        const parts = divideRuns([{ text: first.title }]);
        if (!parts) return null;
        first.title = runsText({ runs: parts[0] });
        next.title = runsText({ runs: parts[1] });
        next.blocks = first.blocks.splice(0);
    } else if (first.blocks.length > 1) {
        const at = Math.ceil(first.blocks.length / 2);
        next.blocks = first.blocks.splice(at);
    } else if (first.blocks[0]?.type === "text") {
        const parts = divideRuns(first.blocks[0].runs);
        if (!parts) return null;
        next.blocks = [
            { ...first.blocks[0], runs: parts[1], list: null, heading: null },
        ];
        first.blocks[0].runs = parts[0];
    } else if (!first.blocks[0]?.caption?.length && first.title.length > 1) {
        const parts = divideRuns([{ text: first.title }]);
        first.title = runsText({ runs: parts[0] });
        next.title = runsText({ runs: parts[1] });
        next.blocks = first.blocks.splice(0);
    } else if (first.blocks[0]?.caption?.length) {
        const caption = first.blocks[0].caption;
        first.blocks[0].caption = [];
        next.blocks = [{ type: "text", runs: caption }];
    } else return null;
    for (const item of [first, next]) {
        if (slide.layout === "image-background") {
            item.layout = "image-background";
            continue;
        }
        const image = item.blocks.some((block) => block.type === "image");
        if (item.layout === "cover" || item.layout === "cover-image")
            item.layout = image ? "cover-image" : "cover";
        else item.layout = image ? "image" : "content";
        delete item.image_ref;
    }
    return [first, next];
}
