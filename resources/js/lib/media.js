export function mediaPosition(background, now = Date.now(), duration = 0) {
    if (!background) return 0;
    let position = Math.max(0, Number(background.position) || 0);
    if (background.playing)
        position +=
            Math.max(0, now - Number(background.anchor_at || now)) / 1000;
    if (duration > 0)
        return background.loop
            ? position % duration
            : Math.min(position, duration);
    return position;
}
export function shouldPlay(background, position, duration) {
    return (
        !!background?.playing &&
        (!duration || background.loop || position < duration - 0.08)
    );
}
let youtubePromise;
export function loadYouTube() {
    if (window.YT?.Player) return Promise.resolve(window.YT);
    if (youtubePromise) return youtubePromise;
    youtubePromise = new Promise((resolve, reject) => {
        const previous = window.onYouTubeIframeAPIReady;
        const timer = setTimeout(() => {
            youtubePromise = null;
            reject(
                new Error(
                    "YouTube took too long to load. Check your connection.",
                ),
            );
        }, 15000);
        window.onYouTubeIframeAPIReady = () => {
            clearTimeout(timer);
            previous?.();
            resolve(window.YT);
        };
        const script = document.createElement("script");
        script.src = "https://www.youtube.com/iframe_api";
        script.onerror = () => {
            clearTimeout(timer);
            youtubePromise = null;
            reject(new Error("YouTube could not load."));
        };
        document.head.append(script);
    });
    return youtubePromise;
}

export function slideshowIndex(background, now = Date.now()) {
    const count = background?.metadata?.slides?.length || 0;
    if (!count) return 0;
    const interval = Math.max(2, Number(background.metadata.interval) || 8);
    const position = mediaPosition(background, now, count * interval);
    return Math.min(count - 1, Math.floor(position / interval));
}

export function mediaKey(background) {
    if (!background) return "";
    return JSON.stringify([
        background.id,
        background.url,
        background.kind === "slideshow"
            ? background.metadata?.slides?.map(slide => [slide.id, slide.url])
            : background.metadata?.slides,
    ]);
}

export function stillSlideshow(background, now = Date.now()) {
    if (background?.kind !== "slideshow") return background;
    return {
        ...background,
        playing: false,
        position:
            slideshowIndex(background, now) *
            (Number(background.metadata.interval) || 8),
        anchor_at: now,
    };
}
