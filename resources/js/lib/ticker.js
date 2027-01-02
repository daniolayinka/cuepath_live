export const tickerDefaults = {
    speed: 80,
    direction: "left",
    position: "bottom",
    loop: true,
    background: "#172239",
    foreground: "#FFFFFF",
    font_size: 40,
    font_family: "Arial",
};
export function tickerText(ticker) {
    return (ticker?.messages || [])
        .map((message) => message.body.trim().replace(/\s+/g, " "))
        .filter(Boolean)
        .join("   •   ");
}
export function tickerHeight(ticker) {
    return Math.ceil((ticker?.config?.font_size || 40) * 1.4 + 24);
}
export function tickerDistance(ticker) {
    return 1920 + Number(ticker?.text_width || 0) + 96;
}
export function tickerOffset(ticker, now = Date.now()) {
    if (!ticker) return 0;
    const distance = tickerDistance(ticker);
    const offset =
        Math.max(0, Number(ticker.offset || 0)) +
        (ticker.playing
            ? (Math.max(0, now - Number(ticker.anchor_at || now)) / 1000) *
              ticker.config.speed
            : 0);
    return ticker.config.loop ? offset % distance : Math.min(offset, distance);
}
export function tickerFinished(ticker, now = Date.now()) {
    return (
        !!ticker &&
        !ticker.config.loop &&
        tickerOffset(ticker, now) >= tickerDistance(ticker)
    );
}
export function tickerX(ticker, now = Date.now()) {
    const offset = tickerOffset(ticker, now);
    return ticker.config.direction === "right"
        ? -Number(ticker.text_width || 0) + offset
        : 1920 - offset;
}
export function tickerPlaybackFields(group, message) {
    if (message) {
        return { message_id: message.id, text_width: measureTicker({ ...group, messages: [message] }) };
    }
    return { text_width: measureTicker(group) };
}
export function measureTicker(ticker) {
    const context = document.createElement("canvas").getContext("2d");
    context.font = `400 ${ticker.config.font_size}px "${ticker.config.font_family}"`;
    return Math.max(
        1,
        Math.ceil(context.measureText(tickerText(ticker)).width),
    );
}
