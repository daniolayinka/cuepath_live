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
