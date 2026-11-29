// The provider token is a view-tracking token, never the private API key.
export function trackBibleView(token) {
    if (!token || typeof window === "undefined") return;
    window.fumsData ||= [];
    window.fums ||= function () {
        window.fumsData.push(arguments);
    };
    if (!document.getElementById("bible-fums")) {
        const script = document.createElement("script");
        script.id = "bible-fums";
        script.async = true;
        script.src = "https://pkg.api.bible/fumsV3.min.js";
        document.head.appendChild(script);
    }
    window.fums("trackView", token);
}
